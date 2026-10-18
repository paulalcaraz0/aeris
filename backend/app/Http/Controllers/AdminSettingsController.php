<?php

namespace App\Http\Controllers;

use App\Models\DensityThreshold;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminSettingsController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        return [
            'user' => $user, 'has_photo' => (bool) $user->profile_photo_path,
            'preferences' => array_merge(['default_area_id' => null, 'date_range' => 'all', 'compact_rows' => false, 'show_grid' => true, 'reduced_motion' => false], $user->dashboard_preferences ?? []),
            'thresholds' => $this->thresholds($request),
            'system' => ['version' => '1.0', 'model' => config('services.ai.model', 'yolov8n.pt'), 'processing' => config('services.ai.mode', 'demo') === 'demo' ? 'Demo processor' : 'Python / OpenCV', 'database' => ['sqlite' => 'SQLite', 'pgsql' => 'PostgreSQL', 'mysql' => 'MySQL', 'sqlsrv' => 'SQL Server'][config('database.default')] ?? config('database.default')],
        ];
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)]]);
        if ($data['email'] !== $user->email) {
            $request->validate(['current_password' => ['required', 'string']]);
            $this->checkPassword($request);
            $data['email_verified_at'] = null;
        }
        $user->forceFill($data)->save();

        return ['user' => $user];
    }

    public function save(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'preferences' => ['required', 'array'],
            'preferences.default_area_id' => ['nullable', 'integer', 'exists:monitoring_areas,id'],
            'preferences.date_range' => ['required', 'in:all,today,7,30'],
            'preferences.compact_rows' => ['required', 'boolean'],
            'preferences.show_grid' => ['required', 'boolean'],
            'preferences.reduced_motion' => ['required', 'boolean'],
        ]);
        $profile = ['name' => $data['name'], 'email' => $data['email']];
        if ($data['email'] !== $user->email) {
            $request->validate(['current_password' => ['required', 'string']]);
            $this->checkPassword($request);
            $profile['email_verified_at'] = null;
        }
        $preferences = array_intersect_key($data['preferences'], array_flip(['default_area_id', 'date_range', 'compact_rows', 'show_grid', 'reduced_motion']));
        $preferences['default_area_id'] ??= null;
        DB::transaction(fn () => $user->forceFill($profile + ['dashboard_preferences' => $preferences])->save());

        return ['user' => $user, 'preferences' => $preferences, 'message' => 'Profile and preferences saved. Dashboard filters apply next time you open it.'];
    }

    private function checkPassword(Request $request): void
    {
        if (! Hash::check((string) $request->input('current_password'), $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password does not match.']);
        }
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => ['required', 'string'], 'password' => ['required', 'string', 'min:8', 'confirmed']]);
        $this->checkPassword($request);
        DB::transaction(function () use ($request, $data) {
            $request->user()->update(['password' => $data['password']]);
            $request->user()->tokens()->where('id', '!=', $request->user()->currentAccessToken()->id)->delete();
        });

        return ['message' => 'Password changed. Other sessions have been signed out.'];
    }

    public function preferences(Request $request)
    {
        $data = $request->validate(['default_area_id' => ['nullable', 'integer', 'exists:monitoring_areas,id'], 'date_range' => ['required', 'in:all,today,7,30'], 'compact_rows' => ['required', 'boolean'], 'show_grid' => ['required', 'boolean'], 'reduced_motion' => ['required', 'boolean']]);
        $request->user()->update(['dashboard_preferences' => $data]);

        return ['preferences' => $data];
    }

    public function uploadPhoto(Request $request)
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048', 'dimensions:max_width=4096,max_height=4096']]);
        $user = $request->user();
        $old = $user->profile_photo_path;
        $path = $request->file('photo')->store('profile-photos', 'local');
        try {
            $user->update(['profile_photo_path' => $path]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return ['message' => 'Profile photo updated.'];
    }

    public function photo(Request $request)
    {
        $path = $request->user()->profile_photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function area(Request $request): ?int
    {
        $data = $request->validate(['area_id' => ['nullable', 'integer', 'exists:monitoring_areas,id']]);

        return isset($data['area_id']) ? (int) $data['area_id'] : null;
    }

    private function thresholds(Request $request): array
    {
        $area = $this->area($request);
        $rows = DensityThreshold::where('monitoring_area_id', $area)->where('is_active', true)->orderBy('minimum_count')->get();
        $inherited = false;
        if ($rows->isEmpty() && $area !== null) {
            $rows = DensityThreshold::whereNull('monitoring_area_id')->where('is_active', true)->orderBy('minimum_count')->get();
            $inherited = true;
        }
        $medium = $rows->firstWhere('classification', 'Medium');
        $high = $rows->firstWhere('classification', 'High');
        $latest = $rows->sortByDesc('updated_at')->first();

        return ['medium_min' => $medium?->minimum_count ?? 5, 'high_min' => $high?->minimum_count ?? 10, 'inherited' => $inherited, 'updated_at' => $latest?->updated_at, 'updated_by' => $latest?->updated_by ? User::find($latest->updated_by)?->name : null];
    }

    public function saveThresholds(Request $request)
    {
        $area = $this->area($request);
        $data = $request->validate(['medium_min' => ['required', 'integer', 'min:1', 'max:1000000'], 'high_min' => ['required', 'integer', 'gt:medium_min', 'max:1000001']]);
        DB::transaction(function () use ($request, $area, $data) {
            // Shared lock serializes replacement of global and area ranges.
            User::where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            DensityThreshold::where('monitoring_area_id', $area)->delete();
            foreach ([['Low', 0, $data['medium_min'] - 1], ['Medium', $data['medium_min'], $data['high_min'] - 1], ['High', $data['high_min'], null]] as [$classification, $min, $max]) {
                $row = new DensityThreshold(['monitoring_area_id' => $area, 'classification' => $classification, 'minimum_count' => $min, 'maximum_count' => $max, 'is_active' => true]);
                $row->forceFill(['updated_by' => $request->user()->id])->save();
            }
        });

        return ['thresholds' => $this->thresholds($request), 'message' => 'Density ranges saved. They apply to new or reprocessed analyses.'];
    }

    public function deactivate(Request $request)
    {
        $request->validate(['current_password' => ['required', 'string']]);
        $this->checkPassword($request);
        DB::transaction(function () use ($request) {
            $admins = User::where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            abort_if($admins->where('account_status', 'active')->where('id', '!=', $request->user()->id)->isEmpty(), 422, 'The last active administrator cannot deactivate their account.');
            $request->user()->update(['account_status' => 'suspended']);
            $request->user()->tokens()->delete();
        });

        return response()->json(['message' => 'Account deactivated. Your recordings were kept.'])->withoutCookie('aeris_dashboard_token', '/dashboard');
    }
}
