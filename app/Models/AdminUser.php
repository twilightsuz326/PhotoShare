<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class AdminUser extends Authenticatable
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_super_admin',
        'is_locked',
        'locked_at',
        'failed_login_attempts',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'is_super_admin' => 'boolean',
        'is_locked' => 'boolean',
        'locked_at' => 'datetime',
        'failed_login_attempts' => 'integer',
        'last_login_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function venues(): BelongsToMany
    {
        return $this->belongsToMany(Venue::class, 'admin_user_venues');
    }

    public function favoritePhotos(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class, 'photo_favorites')
            ->withTimestamps();
    }
}
