<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function show()
    {
        return view('profile.show', ['user'=>Auth::user()]);
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();
        $data = $request->validate(['name' => 'required|string|max:255', 'email' => "required|email|max:255|unique:users,email,{$user->id}"]);
        $user->update($data);
        return back()->with('success', 'Profile saved.');
    }

    public function changePassword(Request $request)
    {
        $request->validate(['current_password'=>'required','password'=>'required|confirmed|min:8']);
        $user = Auth::user();
        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password'=>'Your current password is not correct.']);
        }
        $user->password = Hash::make($request->password);
        $user->save();
        return back()->with('success', 'Password changed.');
    }

    public function updateAvatar(Request $request)
    {
        $request->validate(['avatar'=>'required|image|mimes:jpg,jpeg,png,webp,gif|max:5120']);
        $user = Auth::user();
        $path = $request->file('avatar')->store('avatars','public');
        if ($user->avatar) {
            Storage::disk('public')->delete($user->avatar);
        }
        $user->avatar = $path;
        $user->save();
        return back()->with('success', 'Photo updated.');
    }
}
