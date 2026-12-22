<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

use App\Notifications\ResetPasswordNotification; 
use Illuminate\Support\Facades\DB;
    
class User extends Authenticatable
{
    use \App\Models\Concerns\Audited;   // X01: changes go to the audit log

    public function auditContext(): array
    {
        return ['username' => $this->username];
    }

    /**
     * remember_token (and remember_set_at, Z36) changes on every login / logout; preferences are the user's own view (list order, inbox look).
     * S06: the 2FA key never goes to the log (not even masked: its change is the «two_factor_*» entry), nor the step
     * of the last code (it changes on every sign-in).
     */
    protected function auditIgnored(): array
    {
        return ['remember_token', 'remember_set_at', 'preferences', 'two_factor_secret', 'two_factor_last_step'];
    }

    protected function auditMasked(): array
    {
        return ['password'];
    }

    use HasFactory;

    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name', 'username', 'email', 'role_id', 'password', 'active',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token', 'remember_set_at', 'two_factor_secret', 'two_factor_last_step',
    ];

    /** Z36 (review of Z35 P8): when the «Να με θυμάσαι» token was made, so the server refuses it after the days (RememberLimit) */
    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('remember_token') && ! $user->isDirty('remember_set_at') && \App\Services\Auth\RememberLimit::ready()) {
                $user->remember_set_at = empty($user->getRememberToken()) ? null : now();
            }
        });
    }

    /** S06: the user has set up a code app and confirmed it with a first code */
    public function hasTwoFactor(): bool
    {
        // the stored (encrypted) value: no decryption here, so a key made with another APP_KEY never breaks a page
        return $this->getRawOriginal('two_factor_secret') !== null && $this->two_factor_confirmed_at !== null;
    }

    public function role(){
        return $this->belongsTo('App\Models\Role');
    }

    /** R6a: protocols this user registered */
    public function protocols(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Protocol::class);
    }

    /** R6a: all this user's assignments (διεκπεραίωση and ενημέρωση) */
    public function assignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProtocolAssignment::class);
    }

        /** R6a: διεκπεραίωση assignments of protocols not yet done ("Διεκπεραιώθηκε" empty) */
    public function openAssignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProtocolAssignment::class)->where('type', 'd')
            ->whereHas('protocol', fn ($q) => $q->whereNull('diekp_date'));
    }


    public static function my_active_users(){
        // return User::where('role_id', '!=',   Role::whereRole('Αναγνώστης')->first()->id)->wherenotNull('active')->orderby('name')->get();
        return User::wherenotNull('active')->orderby('name')->get();
    }

    public static function diekperaiosi_name($diekperaiosi){
        $str = 'd';
        foreach(explode(',',$diekperaiosi) as $d){
            if($d && strpos($str,substr($d,0,1))!==false){
                return User::find(ltrim($d, $str))->name;
                break;
            }
        }
        return null;
    }

    /**
     * Βρίσκω τον αριθμό των διαχειριστών
     * αφου βρω τον id του Διαχειριστή
     * @var int
     */
    public function get_num_of_admins(){
        return User::whereRoleId(Role::whereRole('Διαχειριστής')->first()->id)->wherenotNull('active')->count();
    }

    public static function get_writers_and_admins(){
        // return User::where('role_id', '!=',    Role::whereRole('Αναγνώστης')->first()->id)->wherenotNull('active')->orderby('name')->get();
        return User::wherenotNull('active')->orderby('name')->get();
    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Z17a (second security review): the key a reset token is stored under. Laravel uses the e-mail, but here e-mails
     * are not unique (an office mailbox shared by several accounts) and the reset form asks for the user name: a token
     * sent for one account then changed the password of any other account with the same e-mail, an administrator's
     * too. Keyed by the account, a token works only for the account it was sent for. Review of Z17a: by the id, not the
     * user name (up to 255 characters: with a prefix it no longer fitted password_resets.email, VARCHAR(255)).
     */
    public function getEmailForPasswordReset()
    {
        return 'user#'.$this->getKey();
    }

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'preferences' => 'array',   // R3d: App\Support\UserPreferences
        'two_factor_secret' => 'encrypted',   // S06: the code app's key, encrypted with APP_KEY
        'two_factor_confirmed_at' => 'datetime',
        'two_factor_required' => 'boolean',
        'two_factor_last_step' => 'integer',
        'remember_set_at' => 'datetime',   // Z36
        'last_seen_at' => 'datetime',   // S09: App\Support\LastSeen
    ];

    /**
     * Scope a query to only include online users based on session activity.
     */
    public function scopeActiveOnline($query, int $minutes = 5)
    {
        // Convert minutes to a Unix timestamp
        $cutoff = time() - ($minutes * 60);

        return $query->whereExists(function ($subQuery) use ($cutoff) {
            $subQuery->select(DB::raw(1))
                ->from('sessions')
                ->whereColumn('sessions.user_id', 'users.id') // Cleaner than whereRaw
                ->where('last_activity', '>=', $cutoff);
        });
    }

}
