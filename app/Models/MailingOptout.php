<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Someone who asked not to receive news. Keeps only a hash of the e-mail.
 */
class MailingOptout extends Model
{
    protected $fillable = [
        'email_hash',
    ];

    public static function hash(string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'));
    }

    public static function has(string $email): bool
    {
        return static::query()->where('email_hash', self::hash($email))->exists();
    }

    public static function add(string $email): void
    {
        static::query()->firstOrCreate(['email_hash' => self::hash($email)]);
    }

    public static function remove(string $email): void
    {
        static::query()->where('email_hash', self::hash($email))->delete();
    }
}
