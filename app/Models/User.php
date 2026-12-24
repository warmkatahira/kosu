<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'login_id', 'email', 'password', 'role', 'base_id', 'is_active', 'can_view_analysis'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** 権限の定数 */
    public const ROLE_ADMIN = 'admin';               // 管理者

    public const ROLE_BASE_MANAGER = 'base_manager'; // 拠点責任者

    public const ROLE_GENERAL = 'general';           // 一般

    public const ROLE_TABLET = 'tablet';             // タブレット（拠点に置いて工数入力だけに使う）

    /** 権限のラベル（画面表示用） */
    public const ROLE_LABELS = [
        self::ROLE_ADMIN => '管理者',
        self::ROLE_BASE_MANAGER => '拠点責任者',
        self::ROLE_GENERAL => '一般',
        self::ROLE_TABLET => 'タブレット',
    ];

    /** 選んでいる拠点を覚えておくセッションのキー（管理者と、複数の拠点を見られる人） */
    public const SESSION_CURRENT_BASE = 'current_base_id';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'can_view_analysis' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * 初期パスワードを発行して保存し、平文を返す。本人は初回ログイン時に変更が必須になる。
     * タブレットは拠点の共通アカウントなので、変更は求めない。
     *
     * 読み間違えやすい文字（0 O 1 l I）は使わない。
     */
    public function issuePassword(): string
    {
        $characters = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        $password = implode('', array_map(
            fn () => $characters[random_int(0, strlen($characters) - 1)],
            range(1, 12),
        ));

        $this->password = $password;
        $this->must_change_password = ! $this->isTablet();
        $this->save();

        return $password;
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

    /** 拠点のタブレット（工数入力しかしないので、メニューを出さない） */
    public function isTablet(): bool
    {
        return $this->role === self::ROLE_TABLET;
    }

    /** 実績の閲覧・確定済みの修正・荷主/従業員マスタの編集ができるか（拠点責任者・管理者） */
    public function canManageBase(): bool
    {
        return $this->isAdmin() || $this->isBaseManager();
    }

    /** 所属拠点のほかに見られる拠点 */
    public function additionalBases(): BelongsToMany
    {
        return $this->belongsToMany(Base::class);
    }

    /**
     * 見られる拠点（有効なものだけ、表示順）。所属拠点と、ほかに見られる拠点。
     * 管理者も同じ（拠点マスタ・ユーザーマスタは拠点に関係なく使える）。
     *
     * @return Collection<int, Base>
     */
    public function accessibleBases(): Collection
    {
        return Base::active()
            ->where(fn ($q) => $q->whereKey($this->base_id)->orWhereIn('id', $this->additionalBases()->select('bases.id')))
            ->ordered()
            ->get();
    }

    /** ヘッダーで拠点を切り替えられるか（2つ以上の拠点を見られる人） */
    public function canSwitchBase(): bool
    {
        return $this->accessibleBases()->count() > 1;
    }

    /**
     * いま画面に出す拠点。
     *
     * ヘッダーで選んだ拠点（セッション）が見られる拠点なら、その拠点。
     * 未選択なら所属拠点。所属拠点が無効なら、見られる拠点の先頭。
     */
    public function currentBase(): ?Base
    {
        $bases = $this->accessibleBases();

        return $bases->firstWhere('id', session(self::SESSION_CURRENT_BASE))
            ?? $bases->firstWhere('id', $this->base_id)
            ?? $bases->first();
    }

    /** 権限の日本語ラベル */
    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }
}
