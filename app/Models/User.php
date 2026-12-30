<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'contact_id', 'portal_type', 'portal_scope', 'portal_refused_at', 'active', 'permissions', 'invited_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'active' => 'boolean', 'permissions' => 'array', 'invited_at' => 'datetime', 'portal_refused_at' => 'datetime'];
    }

    public const PORTAL_TYPES = ['client' => 'Client', 'ip_partner' => 'IP Partner', 'ip_handler' => 'IP File Handler'];

    /** Portal kind of a client-role login: client (injured person), ip_partner or ip_handler. */
    public function portalType(): ?string
    {
        return $this->role === 'client' ? ($this->portal_type ?: 'client') : null;
    }

    public function isIp(): bool
    {
        return in_array($this->portalType(), ['ip_partner', 'ip_handler'], true);
    }

    /** IP portal logins: the instructing party (Clients directory entry) they work for. */
    public function firm(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CrmRecord::class, 'contact_id');
    }

    /** Directory contacts are split by type: Medical Experts, Clients (instructing parties), Master Directories (the rest). */
    public const CONTACT_SECTIONS = ['experts', 'clients', 'directories'];

    public const CONTACT_TYPES = ['Expert', 'Solicitor', 'Diagnostic Company', 'Rehab Company', 'Insurer', 'Clinic', 'Other'];

    public static function contactSection(?string $type): string
    {
        return ['Expert' => 'experts', 'Solicitor' => 'clients'][$type ?? ''] ?? 'directories';
    }

    /** View: open and search the module. Stored in permissions as the bare module key, e.g. "rehab". */
    public function canAccess(string $module): bool
    {
        return $this->can_($module, 'view');
    }

    /** May open the module's records: those linked to a medical case need access to Medical Cases too. */
    public function canOpen(string $module): bool
    {
        return $this->canAccess($module)
            && ($module === 'cases' || ! isset(config('crm.'.$module.'.fields')['case_id']) || $this->canAccess('cases'));
    }

    /** Edit: create and change records, add notes, upload documents ("rehab:edit"). */
    public function canEdit(string $module): bool
    {
        return $this->can_($module, 'edit');
    }

    /** Delete: archive and restore records, delete documents ("rehab:delete"). */
    public function canDelete(string $module): bool
    {
        return $this->can_($module, 'delete');
    }

    /** Rights on one kind of directory contact, by its type ("Expert", "Solicitor", …). */
    public function canContact(?string $type, string $level = 'view'): bool
    {
        return $this->can_(self::contactSection($type), $level);
    }

    /** The contact types this user may see (or edit / delete). */
    public function contactTypes(string $level = 'view'): array
    {
        return array_values(array_filter(self::CONTACT_TYPES, fn ($type) => $this->canContact($type, $level)));
    }

    private function can_(string $key, string $level): bool
    {
        if (! $this->active || $this->role === 'client') {
            return false;
        }
        if ($this->role === 'admin') {
            return true;
        }
        if ($key === 'contacts') {
            // The directory as a whole: any of its three sections.
            return collect(self::CONTACT_SECTIONS)->contains(fn ($section) => $this->can_($section, $level));
        }
        $permissions = $this->permissions ?? [];

        return in_array($key, $permissions, true) && ($level === 'view' || in_array($key.':'.$level, $permissions, true));
    }
}
