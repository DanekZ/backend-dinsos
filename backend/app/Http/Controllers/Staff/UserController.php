<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreUserRequest;
use App\Http\Requests\Staff\UpdateUserRequest;
use App\Http\Resources\Staff\StaffUserResource;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        return StaffUserResource::collection(
            User::query()->orderBy('id')->paginate($perPage)
        );
    }

    public function show(User $user): StaffUserResource
    {
        return new StaffUserResource($user);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = new User();
        $user->nama = $data['nama'];
        $user->email = $data['email'];
        $user->role = $data['role'];
        $user->aktif = $data['aktif'] ?? true;
        $user->kelurahan_scope_id = $data['kelurahan_scope_id'] ?? null;

        if (isset($data['password']) && $data['password'] !== null) {
            // The model's 'hashed' cast auto-hashes the plaintext value on assignment.
            $user->password = $data['password'];
        }

        $user->save();

        AuditLogger::record('user.create', 'users', $user->id, [], $this->auditSnapshot($user));

        return (new StaffUserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): StaffUserResource
    {
        $data = $request->validated();
        $before = $this->auditSnapshot($user);

        if (array_key_exists('nama', $data)) {
            $user->nama = $data['nama'];
        }
        if (array_key_exists('email', $data)) {
            $user->email = $data['email'];
        }
        if (array_key_exists('role', $data)) {
            $user->role = $data['role'];
        }
        if (array_key_exists('aktif', $data)) {
            $user->aktif = $data['aktif'];
        }
        if (array_key_exists('kelurahan_scope_id', $data)) {
            $user->kelurahan_scope_id = $data['kelurahan_scope_id'];
        }
        if (array_key_exists('password', $data) && $data['password'] !== null) {
            // The model's 'hashed' cast auto-hashes the plaintext value on assignment.
            $user->password = $data['password'];
        }

        $user->save();

        AuditLogger::record('user.update', 'users', $user->id, $before, $this->auditSnapshot($user));

        return new StaffUserResource($user);
    }

    public function destroy(Request $request, User $user): JsonResponse|Response
    {
        if ($request->user()->id === $user->id) {
            return response()->json([
                'message' => 'Anda tidak dapat menghapus akun Anda sendiri.',
                'errors' => [],
            ], 422);
        }

        $before = $this->auditSnapshot($user);
        $id = $user->id;
        $user->delete();

        AuditLogger::record('user.delete', 'users', $id, $before, []);

        return response()->noContent();
    }

    /**
     * Audit snapshot that NEVER includes the password hash or plaintext.
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(User $user): array
    {
        return [
            'id' => $user->id,
            'nama' => $user->nama,
            'email' => $user->email,
            'role' => $user->role->value,
            'kelurahan_scope_id' => $user->kelurahan_scope_id,
            'is_break_glass' => (bool) $user->is_break_glass,
            'aktif' => (bool) $user->aktif,
        ];
    }
}
