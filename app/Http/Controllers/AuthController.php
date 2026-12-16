<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\Business;

class AuthController extends Controller
{
    public function showLogin()
    {
        $hasUsers = User::count() > 0;
        $hasBusinesses = Business::count() > 0;
        $setupMode = !$hasUsers && !$hasBusinesses; // only allow bootstrap when both tables are empty

        return view('login.userLogin', compact('setupMode', 'hasUsers', 'hasBusinesses'));
    }

    public function login(Request $request)
    {
        $request->validate(['email'=>'required|email','password'=>'required']);
        $credentials = $request->only('email','password');
        if (Auth::attempt($credentials, $request->filled('remember'))) {
            $request->session()->regenerate();
            // redirect to dashboard after login
            return redirect()->intended(route('dashboard'));
        }
        return back()->withErrors(['email'=>'Wrong email or password.'])->onlyInput('email');
    }

    public function showRegister()
    {
        if (User::count() > 0) {
            return redirect()->route('login')->with('error','Registration closed');
        }

        // Use the renamed view
        return view('login.userRegister');
    }

    public function register(Request $request)
    {
        if (User::count() > 0) {
            return redirect()->route('login')->with('error','Registration closed');
        }

        $data = $request->validate([
            'name'=>'required|string|max:255',
            'email'=>'required|email|unique:users',
            'password'=>'required|confirmed|min:8',
            'business_name'=>'nullable|string|max:255',
        ]);

        $user = User::create([
            'name'=>$data['name'],
            'email'=>$data['email'],
            'password'=>Hash::make($data['password']),
            'role'=> 'superAdmin', // the first account is always the main admin
        ]);

        Auth::login($user);

        // Create a first business for the first admin
        $businessName = $request->input('business_name') ?: 'My Business';
        $biz = \App\Models\Business::create([
            'name' => $businessName,
            'slug' => \Illuminate\Support\Str::slug($businessName).'-'.\Illuminate\Support\Str::random(6),
        ]);
        $user->businesses()->attach($biz->id, ['role' => 'owner']);
        $request->session()->put('business_id', $biz->id);
        $request->session()->put('business_name', $biz->name);
        // go to dashboard after registration
        return redirect()->route('dashboard')->with('success','Welcome! Your account and first business are ready.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
