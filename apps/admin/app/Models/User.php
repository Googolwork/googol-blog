<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements \Filament\Models\Contracts\FilamentUser, \Filament\Models\Contracts\HasAvatar
{
    public function canAccessPanel(\Filament\Panel $panel): bool { return true; }

    public function getFilamentAvatarUrl(): string
    {
        $initial = e(mb_strtoupper(mb_substr(trim($this->name), 0, 1)) ?: 'G');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48">'
            .'<rect width="48" height="48" fill="#1755cb"/>'
            .'<text x="24" y="33" fill="white" font-family="sans-serif" font-weight="600" font-size="24" text-anchor="middle">'
            .$initial.'</text></svg>';
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
