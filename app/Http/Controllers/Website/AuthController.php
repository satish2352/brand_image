<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Support\AdminSession;
use App\Support\SessionFixation;
use App\Models\WebsiteUser;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\WebsiteOtpMail;
use Throwable;

class AuthController extends Controller
{
    /**
     * Send an OTP, reporting failure instead of throwing.
     *
     * Mail is the one step here that depends on something outside the
     * application — SMTP credentials, a reachable host, a valid From address.
     * When any of that is wrong every one of these calls used to escape as a
     * 500 from inside the mailer, which is both useless to the visitor and, in
     * signup's case, actively harmful: the account row had already been written
     * by then (see signup()).
     *
     * The real reason is logged for whoever has to fix the configuration; the
     * visitor gets told the mail did not go out, not why.
     */
    private function sendOtp(string $email, int $otp): bool
    {
        try {
            Mail::to($email)->send(new WebsiteOtpMail($otp));

            return true;
        } catch (Throwable $e) {
            Log::error('OTP email could not be sent', [
                'email' => $email,
                // The two settings that are wrong in practically every case.
                'mail_from' => config('mail.from.address'),
                'mail_mailer' => config('mail.default'),
            ]);
            \App\Support\MailFailure::report('Website login OTP email', $e);   // the reason goes to Super Admin, not the visitor

            return false;
        }
    }

    /** The one message a visitor sees when the OTP could not be delivered. */
    private const OTP_FAILED_MESSAGE =
        'We could not send the verification code right now. Please try again in a few minutes, '
        . 'or contact us if it keeps happening.';
    public function signup(Request $req)
    {
        $req->validate([
            'signup_name' => 'required',
            'signup_email' => 'required|email',
            'signup_mobile_number' => 'required|digits:10',
            'signup_city' => 'required|string|max:120',
            // The list the registration form offers. Validated against it so a
            // hand-rolled POST cannot store something the admin filters cannot
            // group by.
            'signup_user_type' => 'required|in:' . implode(',', WebsiteUser::USER_TYPES),
            'signup_password' => 'required|min:8',
        ], [
            'signup_city.required' => 'Please enter your city.',
            'signup_user_type.required' => 'Please select a user type.',
            'signup_user_type.in' => 'Please select a valid user type.',
        ]);

        // CHECK EXISTING USER
        $existingUser = WebsiteUser::where('email', $req->signup_email)->first();

        // ACCOUNT DELETED
        if ($existingUser && $existingUser->is_deleted == 1) {
            return response()->json([
                'status' => false,
                'message' => 'Your account has been deleted by admin.'
            ]);
        }

        // ALREADY VERIFIED
        if ($existingUser && $existingUser->is_email_verified == 1) {
            return response()->json([
                'status' => false,
                'message' => 'This email is already registered. Please login.'
            ]);
        }

        // NOT VERIFIED → RESEND OTP
        if ($existingUser && $existingUser->is_email_verified == 0) {

            $otp = rand(100000, 999999);

            $existingUser->update([
                'otp' => $otp,
                'otp_expires_at' => Carbon::now()->addMinutes(2),
            ]);

            if (!$this->sendOtp($existingUser->email, $otp)) {
                return response()->json([
                    'status' => false,
                    'message' => self::OTP_FAILED_MESSAGE,
                ], 503);
            }

            return response()->json([
                'status' => true,
                'email' => $existingUser->email,
                'message' => 'OTP resent to your email'
            ]);
        }

        // NEW USER
        $otp = rand(100000, 999999);

        $user = WebsiteUser::create([
            'name' => $req->signup_name,
            'email' => $req->signup_email,
            'mobile_number' => $req->signup_mobile_number,
            'organisation' => $req->signup_organisation ?? null,
            'city' => $req->signup_city,
            'user_type' => $req->signup_user_type,
            'gst' => $req->signup_gst ?? null,
            'password' => Hash::make($req->signup_password),
            'otp' => $otp,
            'otp_expires_at' => Carbon::now()->addMinutes(2),
            'is_email_verified' => 0,
            'is_active' => 0,
            'is_deleted' => 0,
        ]);

        // The row exists by now, so a failed send cannot just bubble up: the
        // address would be left registered but unverified, and every retry would
        // fall into the "NOT VERIFIED → RESEND OTP" branch above and fail there
        // too. "Already registered" never fires for it either, because that is
        // gated on is_email_verified. The address would be unusable for good.
        // Undo the registration instead, so the visitor can simply try again.
        if (!$this->sendOtp($user->email, $otp)) {
            // A real delete, not the is_deleted flag: the flag would leave the
            // row behind and the "account has been deleted by admin" check at
            // the top of this method would then block the address instead.
            $user->delete();

            return response()->json([
                'status' => false,
                'message' => self::OTP_FAILED_MESSAGE,
            ], 503);
        }

        return response()->json([
            'status' => true,
            'email' => $user->email,
            'message' => 'OTP sent to your email'
        ]);
    }

    public function verifyOtp(Request $req)
    {
        $req->validate([
            'email' => 'required|email',
            'otp' => 'required'
        ]);

        $user = WebsiteUser::where('email', $req->email)->first();

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found']);
        }

        // OTP ALREADY USED / NOT GENERATED
        if (!$user->otp || !$user->otp_expires_at) {
            return response()->json([
                'status' => false,
                'message' => 'OTP expired. Please request a new OTP.'
            ]);
        }

        // if (Carbon::now()->gt($user->otp_expires_at)) {
        //     return response()->json(['status' => false, 'message' => 'OTP expired']);
        // }

        $graceSeconds = 5;

        if (Carbon::now()->gt($user->otp_expires_at->copy()->addSeconds($graceSeconds))) {
            return response()->json([
                'status' => false,
                'message' => 'OTP expired'
            ]);
        }

        if ((string)$user->otp !== (string)$req->otp) {
            return response()->json(['status' => false, 'message' => 'Invalid OTP, please check and enter correct OTP']);
        }

        $user->update([
            'otp' => null,
            'otp_expires_at' => null,
            'is_email_verified' => 1,
            'is_active' => 1,
        ]);

        Auth::guard('website')->login($user);

        return response()->json([
            'status' => true,
            'message' => 'Account verified successfully'
        ]);
    }

    public function resendOtp(Request $req)
    {
        $req->validate(['email' => 'required|email']);

        $user = WebsiteUser::where('email', $req->email)
            ->where('is_deleted', 0)
            ->first();

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'Email not registered.']);
        }

        $otp = rand(100000, 999999);

        $user->update([
            'otp' => $otp,
            'otp_expires_at' => Carbon::now()->addMinutes(2),
        ]);

        if (!$this->sendOtp($user->email, $otp)) {
            return response()->json([
                'status' => false,
                'message' => self::OTP_FAILED_MESSAGE,
            ], 503);
        }

        return response()->json(['status' => true, 'message' => 'OTP resent']);
    }


    public function login(Request $req)
    {
        // VALIDATION
        $req->validate([
            'login_email' => 'required|email',
            'login_password' => 'required',
        ], [
            'login_email.required' => 'Please enter email ID.',
            'login_email.email' => 'Enter a valid email address.',
            'login_password.required' => 'Please enter password.',
        ]);

        // GET USER
        $user = WebsiteUser::where('email', $req->login_email)->first();

        // EMAIL NOT FOUND
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'You need to sign up first, and then you can log in.'
            ]);
        }

        // ACCOUNT DELETED BY ADMIN
        if ($user->is_deleted == 1) {
            return response()->json([
                'status' => false,
                'message' => 'Your account has been deleted by admin.'
            ]);
        }

        // PASSWORD WRONG
        if (!Hash::check($req->login_password, $user->password)) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid password.'
            ]);
        }
        //  ACCOUNT INACTIVE CHECK ( MAIN FIX)
        if ($user->is_active == 0) {
            return response()->json([
                'status' => false,
                'message' => 'Your account is inactive. Please contact admin to activate your account.'
            ]);
        }
        // STORE SESSION
        // session(['website_user' => $user]);
        Auth::guard('website')->login($user);
        SessionFixation::protect($req);
        $req->session()->forget('order_id'); // clear stale order from any previous session
        return response()->json([
            'status' => true,
            'message' => 'Login successful!'
        ]);
    }



    public function logout(Request $request)
    {
        Auth::guard('website')->logout();

        // Not invalidate() on its own: admin mode is a separate login sharing
        // this browser session, and wiping the session wholesale would sign a
        // team member out of the panel as well just for leaving a customer
        // account. The session is still replaced — only admin mode rides over.
        AdminSession::invalidateKeepingAdmin($request);

        return redirect('/')->with('success', 'Logged out successfully!');
    }
}
