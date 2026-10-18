<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255'], 'account_type' => ['nullable', 'in:student,employee'], 'account_status' => ['nullable', 'in:active,pending,suspended']]);
        $query = User::query();
        if (! empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));
        }
        foreach (['account_type', 'account_status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        $page = $query->withCount('videoUploads')->latest('id')->paginate(8)->toArray();
        $page['metrics'] = [
            'registered' => User::count(), 'students' => User::where('account_type', 'student')->count(),
            'employees' => User::where('account_type', 'employee')->count(),
            'active' => User::where('account_status', 'active')->count(),
            'pending' => User::where('account_status', 'pending')->count(),
            'suspended' => User::where('account_status', 'suspended')->count(),
        ];

        return $page;
    }

    private function rules(?User $user = null): array
    {
        return [
            'name' => [$user ? 'sometimes' : 'required', 'required', 'string', 'max:255'],
            'email' => [$user ? 'sometimes' : 'required', 'required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'account_type' => [$user ? 'sometimes' : 'required', 'required', 'in:student,employee'],
            'account_status' => ['required', 'in:active,pending,suspended'],
            'password' => [$user ? 'sometimes' : 'required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $data['role'] = 'user';

        return response()->json(User::create($data), 201);
    }

    private function guardAccess(Request $request, User $user, string $role, string $status): void
    {
        if ($role === $user->role && $status === 'active') {
            return;
        }
        abort_if($request->user()->id === $user->id, 422, 'You cannot remove your own administrator access.');
        abort_if($user->isAdmin() && $user->account_status === 'active' && User::where('role', 'admin')->where('account_status', 'active')->where('id', '!=', $user->id)->count() === 0, 422, 'At least one active administrator is required.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate($this->rules($user));

        return DB::transaction(function () use ($request, $user, $data) {
            User::where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            $user->refresh();
            $this->guardAccess($request, $user, $user->role, $data['account_status']);
            $user->update($data);
            if ($user->account_status !== 'active' || isset($data['password'])) {
                $user->tokens()->delete();
            }

            return $user;
        });
    }

    public function resetPassword(Request $request, User $user)
    {
        $data = $request->validate(['password' => ['required', 'string', 'min:8', 'confirmed']]);
        abort_if($request->user()->id === $user->id, 422, 'Use a separate administrator to reset your password.');
        DB::transaction(function () use ($user, $data) {
            $user->update($data);
            $user->tokens()->delete();
        });

        return ['message' => 'Password updated. Existing sessions were signed out.'];
    }

    public function updateRole(Request $request, User $user)
    {
        $data = $request->validate(['role' => ['required', 'in:user,admin']]);

        return DB::transaction(function () use ($request, $user, $data) {
            User::where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            $user->refresh();
            $this->guardAccess($request, $user, $data['role'], $user->account_status);
            $user->update($data);
            $user->tokens()->delete();

            return $user;
        });
    }

    public function destroy(Request $request, User $user)
    {
        return DB::transaction(function () use ($request, $user) {
            User::where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            $user->refresh();
            abort_if($request->user()->id === $user->id, 422, 'You cannot delete your own account.');
            $this->guardAccess($request, $user, 'user', 'suspended');
            $user->tokens()->delete();
            $user->delete();

            return response()->noContent();
        });
    }
}
