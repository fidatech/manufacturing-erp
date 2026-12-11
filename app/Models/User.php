<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasFactory, HasRoles, Notifiable;

    /** The role that may do everything. It cannot be edited or removed. */
    public const ADMIN_ROLE = 'Administrator';

    protected $fillable = ['name', 'email', 'password', 'is_active', 'calendar', 'locale', 'signature_path', 'signature_enabled', 'signature_on_delivery'];

    protected $hidden = ['password', 'remember_token'];

    /** One or two capital letters for the avatar, e.g. "Ahmad Karimi" gives "AK". */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn (string $word) => mb_substr($word, 0, 1), array_slice($words, 0, 2));

        return mb_strtoupper(implode('', $letters)) ?: '?';
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ADMIN_ROLE);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /** The name with the job the person does here, for papers they sign: "Hameed · Lab Manager". */
    /** The person's signature or stamp, inside the page itself; null when they have not uploaded one. */
    public function signatureImage(): ?string
    {
        static $made = [];
        $path = $this->signature_path;
        if (! $this->signsPapers() || ! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return null;
        }

        return $made[$path] ??= 'data:'.(\Illuminate\Support\Facades\Storage::disk('local')->mimeType($path) ?: 'image/png')
            .';base64,'.base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($path));
    }

    /** False when the person turned their signature off: their papers carry no signature and no signature label. */
    public function signsPapers(): bool
    {
        return $this->signature_enabled === null || (bool) $this->signature_enabled;
    }

    /**
     * Whether a delivery note or GRN made by $maker shows the signature box and 'received by':
     * no when the maker turned their signature off, or turned it off for delivery notes and GRNs.
     */
    public static function signsDelivery(?self $maker): bool
    {
        return ! $maker || ($maker->signsPapers() && ($maker->signature_on_delivery === null || (bool) $maker->signature_on_delivery));
    }

    /** Whether a paper made by $maker shows its signature box (unknown maker: yes, as before). */
    public static function signs(?self $maker): bool
    {
        return ! $maker || $maker->signsPapers();
    }

    /** Who made a paper (its created_by, or its creator), to print their signature on it. */
    public static function maker(?object $record): ?self
    {
        if (! $record) {
            return null;
        }
        if (method_exists($record, 'creator') && $record->creator instanceof self) {
            return $record->creator;
        }
        $id = $record->created_by ?? null;

        return $id ? self::find($id) : null;
    }

    public function signature(): string
    {
        $role = $this->getRoleNames()->first();

        return $role && $role !== $this->name ? $this->name.' · '.__($role) : $this->name;
    }
}
