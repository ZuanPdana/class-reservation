<?php

use App\Models\Category;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** A UTC instant written as Jakarta wall-clock time. */
function jakarta(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'Asia/Jakarta')->utc();
}

function adminUser(): User
{
    return User::factory()->create(['role' => 'Admin']);
}

/**
 * A room open 08:00–16:00 daily with a Penyewa allowed to book its category.
 *
 * @param  array<string, mixed>  $roomAttributes
 * @return array{0: User, 1: Room, 2: Category}
 */
function bookableRoom(array $roomAttributes = []): array
{
    $category = Category::factory()->create();
    $room = Room::factory()->openDaily()->create(['category_id' => $category->id, ...$roomAttributes]);
    $tenant = User::factory()->create();
    $tenant->categories()->attach($category->id, ['granted_at' => now()]);

    return [$tenant, $room, $category];
}
