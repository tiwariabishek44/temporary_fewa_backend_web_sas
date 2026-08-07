<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class AdminUser extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'admin_users';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'last_login_at',
        'sub_org_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Role>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'admin_user_has_roles')->withTimestamps();
    }

    /**
     * @return BelongsToMany<Permission>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'admin_user_has_permissions')->withTimestamps();
    }

    public function hasRole(string $roleName): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains(fn (Role $role) => $role->name === $roleName);
    }

    public function hasPermission(string $permissionName): bool
    {
        $this->loadMissing(['roles.permissions', 'permissions']);

        if ($this->hasRole('superadmin')) {
            return true;
        }

        $direct = $this->permissions->contains(fn (Permission $permission) => $permission->name === $permissionName);

        if ($direct) {
            return true;
        }

        return $this->roles->contains(function (Role $role) use ($permissionName): bool {
            return $role->permissions->contains(fn (Permission $permission) => $permission->name === $permissionName);
        });
    }

    /**
     * @return BelongsTo<SubOrg, $this>
     */
    public function subOrg(): BelongsTo
    {
        return $this->belongsTo(SubOrg::class, 'sub_org_id');
    }

    /**
     * True when this admin is a master admin spanning all suborgs (i.e.
     * sub_org_id is null); false when scoped to one suborg.
     */
    public function isMasterAdmin(): bool
    {
        return $this->sub_org_id === null;
    }

    /**
     * @return HasOne<AdminMailAccount, $this>
     */
    public function mailAccount(): HasOne
    {
        return $this->hasOne(AdminMailAccount::class);
    }

    /**
     * @return HasMany<MailMessage, $this>
     */
    public function mailMessages(): HasMany
    {
        return $this->hasMany(MailMessage::class);
    }

    /**
     * @return HasMany<MailContact, $this>
     */
    public function mailContacts(): HasMany
    {
        return $this->hasMany(MailContact::class);
    }
}
