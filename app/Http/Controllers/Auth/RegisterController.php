<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

use App\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Foundation\Auth\RegistersUsers;
use App\Support\Registration;
use Illuminate\Http\Request;

class RegisterController extends Controller implements HasMiddleware
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers {
        register as traitRegister;
    }

    /**
     * Where to redirect users after registration.
     *
     * @var string
     */
    protected $redirectTo = '/home/list';

    /** Who may use this controller (was the constructor's \$this->middleware(), N02). */
    public static function middleware(): array
    {
        return [
            new Middleware('guest'),
        ];
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @param  array  $data
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
    }

    /** Registration form: only while the installation has no administrator yet. */
    public function showRegistrationForm()
    {
        if (!Registration::isOpen()) {
            return redirect('login');
        }
        $allowregister = true;
        return view('auth.register', compact('allowregister'));
    }

    /** Refuse registration once an administrator exists (security fix S00). */
    public function register(Request $request)
    {
        $closed = 'Η εγγραφή νέων χρηστών είναι κλειστή. Νέους χρήστες δημιουργεί ο Διαχειριστής.';
        abort_unless(Registration::isOpen(), 403, $closed);

        // Z17a (second security review): one registration at a time, the check made again inside, so two sent at the
        // same moment cannot both become administrator (the first one closes registration)
        $lock = \Illuminate\Support\Facades\Cache::lock('registration', 30);
        abort_unless($lock->block(10), 429);
        try {
            abort_unless(Registration::isOpen(), 403, $closed);

            return $this->traitRegister($request);
        } finally {
            $lock->release();
        }
    }

    /** The only self-registered user is the first administrator; registration then closes. */
    protected function create(array $data)
    {
        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role_id' => Registration::adminRoleId(),
            'active' => 1,
        ]);
        Registration::close();

        return $user;
    }
}
