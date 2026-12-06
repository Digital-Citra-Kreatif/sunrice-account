<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Sunrice\Account\Auth\Actions\SignInWithGoogle;
use Sunrice\Account\Profiles\Models\Profile;

it('forgets the account\'s own records when its user is deleted', function (): void {
    $ana = siteUser(['email' => 'ana@example.com']);
    Profile::forUser($ana)->forceFill(['phone' => '0812 3456', 'accepts_marketing' => true])->save();
    DB::table(SignInWithGoogle::TABLE)->insert(['user_id' => $ana->id, 'provider' => 'google', 'provider_id' => 'g-1', 'email' => 'ana@example.com', 'created_at' => now(), 'updated_at' => now()]);
    $budi = siteUser(['email' => 'budi@example.com']);
    Profile::forUser($budi)->forceFill(['phone' => '0899'])->save();

    $ana->delete();

    expect(Profile::query()->where('user_id', $ana->id)->exists())->toBeFalse()
        ->and(DB::table(SignInWithGoogle::TABLE)->where('user_id', $ana->id)->exists())->toBeFalse()
        ->and(Profile::forUser($budi)->phone)->toBe('0899');
});
