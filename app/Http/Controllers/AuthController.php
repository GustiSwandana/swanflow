<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

class AuthController extends Controller
{
    /**
     * Show the mobile-first login form.
     */
    public function showLoginForm(Request $request): View|RedirectResponse
    {
        if ($request->has('expired') || $request->has('timeout') || session('session_expired')) {
            if (Auth::check()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        } elseif (Auth::check()) {
            return redirect()->route('dashboard');
        }

        // Ensure primary user Gusti Swandana exists in database
        $enrolledUser = User::getPrimaryUser();
        $hasBiometrics = $enrolledUser->biometricCredentials()->whereNotNull('public_key')->exists();
        $deviceBiometric = FaceIdController::resolveDeviceCredential($request);
        $isDeviceBiometricBound = $deviceBiometric !== null && $deviceBiometric->hasCryptographicKey();

        return view('auth.login', [
            'enrolledUser' => $enrolledUser,
            'hasBiometrics' => $hasBiometrics,
            'isDeviceBiometricBound' => $isDeviceBiometricBound,
            'deviceBiometricName' => $deviceBiometric?->device_name,
        ]);
    }

    /**
     * Handle standard email & password login.
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();
            $request->session()->put('last_activity_time', now()->timestamp);

            return redirect()->intended(route('dashboard'))
                ->with('success', 'Selamat datang kembali, '.Auth::user()->name.'!');
        }

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request): RedirectResponse|JsonResponse
    {
        $isTimeout = $request->has('expired') || $request->has('timeout');
        $recallerName = Auth::guard()->getRecallerName();

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $forgetCookie = $isTimeout ? null : Cookie::forget($recallerName);

        if ($request->wantsJson() || $request->ajax()) {
            $response = response()->json([
                'success' => true,
                'session_expired' => $isTimeout,
                'redirect' => route('login', $isTimeout ? ['expired' => 1] : []),
            ]);

            return $forgetCookie ? $response->withCookie($forgetCookie) : $response;
        }

        if ($isTimeout) {
            return redirect()->route('login', ['expired' => 1])
                ->with('warning', 'Sesi Anda telah terkunci karena tidak aktif selama 5 menit demi keamanan akun keuangan Anda. Silakan masukkan PIN atau gunakan Biometrik.');
        }

        return redirect()->route('login')
            ->with('success', 'Anda telah berhasil keluar.')
            ->withCookie($forgetCookie);
    }

    /**
     * Refresh the active session timestamp (heartbeat).
     */
    public function keepAlive(Request $request): JsonResponse
    {
        if (Auth::check()) {
            $request->session()->put('last_activity_time', now()->timestamp);

            return response()->json([
                'status' => 'active',
                'timestamp' => now()->timestamp,
            ]);
        }

        return response()->json([
            'status' => 'unauthenticated',
            'session_expired' => true,
            'redirect' => route('login', ['expired' => 1]),
        ], 401);
    }

    /**
     * Handle 6-digit PIN verification (Mobile Banking quick unlock).
     */
    public function verifyPin(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'size:6', 'regex:/^[0-9]+$/'],
        ], [
            'pin.required' => 'PIN wajib diisi.',
            'pin.size' => 'PIN harus terdiri dari 6 digit angka.',
            'pin.regex' => 'PIN hanya boleh berisi angka.',
        ]);

        $user = User::getPrimaryUser();

        if (! $user->verifyPin($validated['pin'])) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'PIN yang Anda masukkan salah.',
                ], 422);
            }

            return back()->withErrors(['pin' => 'PIN yang Anda masukkan salah.']);
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->put('last_activity_time', now()->timestamp);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'redirect' => route('dashboard'),
                'message' => 'Selamat datang kembali, '.$user->name.'!',
            ]);
        }

        return redirect()->intended(route('dashboard'))
            ->with('success', 'Selamat datang kembali, '.$user->name.'!');
    }
}
