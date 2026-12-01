<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Auth\AuthenticatesUsers;

class LoginController extends Controller implements HasMiddleware
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/chkForUpdates';

    /** Who may use this controller (was the constructor's \$this->middleware(), N02). */
    public static function middleware(): array
    {
        return [
            new Middleware('guest', except: ['logout']),
        ];
    }

    /**
    * παρακαπτω το AuthenticatesUsers.php να χρησιμοποιεί username αντί για email
    **/
    public function username()
    {
        return 'username';
    }

    /**
     * R6a: only active accounts log in ("Ενεργός" on the users page). Before, the box only hid the user from
     * the assignment lists: an inactive user could still log in.
     */
    protected function credentials(Request $request)
    {
        return $request->only($this->username(), 'password') + ['active' => fn ($query) => $query->whereNotNull('active')];
    }

    public function showLoginForm()
    {
        $allowregister = \App\Support\Registration::isOpen();
        return view('welcome', compact('allowregister'));   // W01: the first page and the sign-in form in one
    }

    /**
     * GΘ
     * ΕΚΑΝΑ OVERIDE ΓΙΑ ΝΑ ΔΙΑΓΡΑΦΩ ΤΑ MAIL ΣΤΟΝ public/tmp
     * 
     * Log the user out of the application.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function logout(Request $request)
    {

        Storage::disk('tmp')->deleteDirectory('u' . Auth()->user()->id);

        $this->guard()->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($response = $this->loggedOut($request)) {
            return $response;
        }

        return $request->wantsJson()
            ? new JsonResponse([], 204)
            : redirect('/');
    }


}
