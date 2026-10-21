<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserSettingsController extends AdminSettingsController
{
    public function show(Request $request)
    {
        $settings = parent::show($request);
        unset($settings['thresholds']);

        return $settings;
    }

    public function save(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'preferences' => ['required', 'array'],
            'preferences.default_area_id' => ['nullable', 'integer', Rule::exists('monitoring_areas', 'id')->where('is_active', true)],
            'preferences.date_range' => ['required', 'in:all,today,7,30'],
            'preferences.compact_rows' => ['required', 'boolean'],
            'preferences.show_grid' => ['required', 'boolean'],
            'preferences.reduced_motion' => ['required', 'boolean'],
        ]);
        $profile = ['name' => $data['name'], 'email' => $data['email']];
        if ($data['email'] !== $user->email) {
            $this->verifyPassword($request);
            $profile['email_verified_at'] = null;
        }
        $preferences = array_intersect_key($data['preferences'], array_flip(['default_area_id', 'date_range', 'compact_rows', 'show_grid', 'reduced_motion']));
        $preferences['default_area_id'] ??= null;
        DB::transaction(fn () => $user->forceFill($profile + ['dashboard_preferences' => $preferences])->save());

        return ['user' => $user, 'preferences' => $preferences, 'message' => 'Profile and preferences saved. Dashboard defaults apply next time you open it.'];
    }

    private function verifyPassword(Request $request): void
    {
        $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check($request->input('current_password'), $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password does not match.']);
        }
    }

    public function deactivate(Request $request)
    {
        if ($request->user()->isAdmin()) {
            return parent::deactivate($request);
        }
        $this->verifyPassword($request);
        DB::transaction(function () use ($request) {
            $request->user()->update(['account_status' => 'suspended']);
            $request->user()->tokens()->delete();
        });

        return response()->json(['message' => 'Account deactivated. Your recordings were kept.'])->withoutCookie('aeris_dashboard_token', '/dashboard');
    }
}
