<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class AdminUser extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'admin_users';

    public $timestamps = false;

    protected $fillable = [
        'username',
        'password_hash',
        'display_name',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function verifyPassword(string $plain): bool
    {
        $row = DB::selectOne(
            'SELECT (password_hash = crypt(?, password_hash)) AS ok FROM admin_users WHERE id = ?',
            [$plain, $this->id],
        );

        return (bool) ($row->ok ?? false);
    }

    /**
     * Hash de contraseña con pgcrypto (mismo algoritmo que el seed: crypt + gen_salt('bf')).
     */
    public static function hashPassword(string $plain): string
    {
        $row = DB::selectOne("SELECT crypt(?, gen_salt('bf')) AS hash", [$plain]);

        return (string) ($row->hash ?? '');
    }
}