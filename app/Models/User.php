<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'login_id', 'password', 'role', 'base_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** 権限の定数 */
    public const ROLE_ADMIN = 'admin';               // 管理者

    public const ROLE_BASE_MANAGER = 'base_manager'; // 拠点責任者

    public const ROLE_GENERAL = 'general';           // 一般（拠点のタブレット）

    /** 権限のラベル（画面表示用） */
    public const ROLE_LABELS = [
        self::ROLE_ADMIN => '管理者',
        self::ROLE_BASE_MANAGER => '拠点責任者',
        self::ROLE_GENERAL => '一般',
    ];

    /** 管理者が選んでいる拠点を覚えておくセッションのキー */
    public const SESSION_CURRENT_BASE = 'current_base_id';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /** 所属拠点 */
    public function base(): BelongsTo
    {
        return $this->belongsTo(Base::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isBaseManager(): bool
    {
        return $this->role === self::ROLE_BASE_MANAGER;
    }

    public function isGeneral(): bool
    {
        return $this->role === self::ROLE_GENERAL;
    }

    /** 実績の閲覧・確定済みの修正・荷主/従業員マスタの編集ができるか（拠点責任者・管理者） */
    public function canManageBase(): bool
    {
        return $this->isAdmin() || $this->isBaseManager();
    }

    /**
     * いま画面に出す拠点。
     *
     * 管理者は全拠点を扱うので、ヘッダーで選んだ拠点（セッション）。未選択なら先頭の有効な拠点。
     * それ以外は所属拠点で固定（選び直せない）。
     */
    public function currentBase(): ?Base
    {
        if (! $this->isAdmin()) {
            return $this->base;
        }

        $selectedId = session(self::SESSION_CURRENT_BASE);

        return Base::active()->ordered()->find($selectedId)
            ?? Base::active()->ordered()->first();
    }

    /** 権限の日本語ラベル */
    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }
}
