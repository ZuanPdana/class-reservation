<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\AccountPasswordLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_user')
            ->withPivot(['granted_by', 'granted_at', 'revoked_at'])
            ->withTimestamps();
    }

    public function managedRooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'room_managers')
            ->withTimestamps();
    }

    public function managedCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_managers')
            ->withTimestamps();
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'owner_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'Admin';
    }

    public function isManager(): bool
    {
        return $this->role === 'Pengelola';
    }

    public function isTenant(): bool
    {
        return $this->role === 'Penyewa';
    }

    public function managesRoom(Room $room): bool
    {
        return $this->managedRooms()->whereKey($room->id)->exists();
    }

    public function managesCategory(Category $category): bool
    {
        return $this->managedCategories()->whereKey($category->id)->exists();
    }

    public function hasActiveCategoryAccess(int $categoryId): bool
    {
        return $this->categories()
            ->wherePivotNull('revoked_at')
            ->where('categories.id', $categoryId)
            ->where('categories.is_active', true)
            ->exists();
    }

    public function activeCategoryIds(): array
    {
        return $this->categories()
            ->wherePivotNull('revoked_at')
            ->where('categories.is_active', true)
            ->pluck('categories.id')
            ->all();
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new AccountPasswordLink($token));
    }
}
