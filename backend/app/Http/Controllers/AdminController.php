<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class AdminController extends Controller
{
    public function loginForm(): Response
    {
        return response()->view('admin.login')->header('Cache-Control', 'no-store, private');
    }

    public function login(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string|max:64',
            'password' => 'required|string|max:72',
        ]);
        if ($validator->fails()) {
            return redirect()->away(route('admin.login', absolute: false))
                ->withErrors($validator)->onlyInput('username');
        }

        $credentials = $validator->validated();
        $admin = DB::table('admin_accounts')->where('username', $credentials['username'])->first();

        if (strlen($credentials['password']) > 72 || ! $admin || ! Hash::check($credentials['password'], $admin->password)) {
            return redirect()->away(route('admin.login', absolute: false))
                ->withErrors(['username' => 'Invalid username or password.'])->onlyInput('username');
        }

        $request->session()->regenerate();
        $request->session()->put('admin', ['id' => $admin->id, 'password_hash' => $admin->password]);

        return redirect()->away(route('admin.dashboard', absolute: false));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away(route('admin.login', absolute: false));
    }
}
