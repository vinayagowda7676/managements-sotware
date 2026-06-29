<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Lab404\Impersonate\Impersonate;

class ImpersonateController extends Controller
{
    public function start(Request $request, $userId)
    {
        // SECURITY: only super admins may impersonate, and only "company" accounts
        // may be impersonated. Without these checks any authenticated user could
        // browse to /impersonate/{id} and take over any account (incl. super admin).
        if (!auth()->check() || !auth()->user()->canImpersonate()) {
            abort(403, __('You are not authorized to impersonate users.'));
        }

        $user = User::findOrFail($userId);

        if (!$user->canBeImpersonated()) {
            abort(403, __('This user cannot be impersonated.'));
        }

        $originalUserId = auth()->id();

        // Login as the target user first
        auth()->loginUsingId($userId);
        // Then store original user ID in session
        session()->put('impersonated_user_id', $userId);
        session()->put('impersonated_by', $originalUserId);
        session()->save();
        
        return redirect('/dashboard')->with('success', __('Now impersonating :name', ['name' => $user->name]));
    }

    public function leave(Request $request)
    {
        $originalUserId = session('impersonated_by');
        if ($originalUserId) {
            auth()->loginUsingId($originalUserId);
            session()->forget('impersonated_by');
            session()->forget('impersonated_user_id');
            session()->save();
        }
        
        return redirect('/companies')->with('success', __('Returned to admin panel'));
    }
}