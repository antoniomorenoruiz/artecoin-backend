<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index(): JsonResponse
    {
        $users = AdminUser::query()
            ->orderBy('id')
            ->get(['id', 'username', 'display_name', 'role', 'is_active', 'created_at']);

        return response()->json([
            'data' => $users->map(fn (AdminUser $user) => $this->userPayload($user))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._-]+$/', Rule::unique('admin_users', 'username')],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'role' => ['required', 'string', Rule::in(['admin', 'editor'])],
        ]);

        $user = AdminUser::query()->create([
            'username' => $validated['username'],
            'password_hash' => AdminUser::hashPassword($validated['password']),
            'display_name' => $validated['display_name'] ?? null,
            'role' => $validated['role'],
            'is_active' => true,
        ]);

        return response()->json(['data' => $this->userPayload($user->fresh())], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = AdminUser::query()->find($id);
        if ($user === null) {
            return response()->json(['message' => 'Usuario no encontrado.'], 404);
        }

        $validated = $request->validate([
            'display_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'role' => ['sometimes', 'string', Rule::in(['admin', 'editor'])],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:255'],
        ]);

        if (array_key_exists('display_name', $validated)) {
            $user->display_name = $validated['display_name'];
        }
        if (array_key_exists('role', $validated)) {
            $user->role = $validated['role'];
        }
        if (array_key_exists('is_active', $validated)) {
            $user->is_active = $validated['is_active'];
        }
        if (! empty($validated['password'] ?? null)) {
            $user->password_hash = AdminUser::hashPassword($validated['password']);
        }

        $user->save();

        return response()->json(['data' => $this->userPayload($user->fresh())]);
    }

    public function changeOwnPassword(Request $request): JsonResponse
    {
        /** @var AdminUser|null $user */
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'max:255', 'different:current_password'],
        ]);

        if (! $user->verifyPassword($validated['current_password'])) {
            return response()->json(['message' => 'La contraseña actual no es correcta.'], 422);
        }

        $user->password_hash = AdminUser::hashPassword($validated['new_password']);
        $user->save();

        return response()->json(['message' => 'Contraseña actualizada.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(AdminUser $user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'display_name' => $user->display_name,
            'role' => $user->role,
            'is_active' => (bool) $user->is_active,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}