<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * 登録したユーザー本人への案内（ログインURL・ログインID・初期パスワード）。
 *
 * キューに入れると初期パスワードの平文が jobs テーブルに残るので、その場で送る。
 */
class UserRegistered extends Mailable
{
    public function __construct(
        public readonly User $user,
        public readonly string $password,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '【'.config('app.name').'】アカウント登録のお知らせ');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.user-registered', with: ['loginUrl' => route('login')]);
    }
}
