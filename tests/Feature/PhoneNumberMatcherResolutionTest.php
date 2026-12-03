<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PhoneNumberMatcher;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * This project's test suite runs against the real development database (no
 * RefreshDatabase — see phpunit.xml), so every test here runs inside a transaction
 * that is rolled back in tearDown, leaving no trace regardless of assertion outcome.
 *
 * Fixture phone numbers deliberately use the 555xxxxx range, which doesn't collide
 * with any real Mqawel+ user phone — a collision would make the match ambiguous
 * and fail the test, since findUniqueMatch is intentionally conservative.
 */
class PhoneNumberMatcherResolutionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_matches_a_local_number_against_a_full_international_incoming_number(): void
    {
        $user = User::factory()->create(['phone' => '55501111']);

        $match = PhoneNumberMatcher::findUniqueMatch('96855501111');

        $this->assertNotNull($match);
        $this->assertSame($user->id, $match->id);
    }

    public function test_does_not_match_when_two_users_independently_match_via_different_suffix_lengths(): void
    {
        // Incoming "96855502222" matches user A's 8-digit phone on the last 8 digits,
        // AND independently matches user B's 9-digit phone on the last 9 digits.
        User::factory()->create(['phone' => '55502222']);
        User::factory()->create(['phone' => '855502222']);

        $this->assertNull(PhoneNumberMatcher::findUniqueMatch('96855502222'));
    }

    public function test_does_not_match_numbers_shorter_than_the_minimum_length(): void
    {
        User::factory()->create(['phone' => '4449']);

        $this->assertNull(PhoneNumberMatcher::findUniqueMatch('974449'));
    }

    public function test_returns_null_when_nothing_matches(): void
    {
        User::factory()->create(['phone' => '55503333']);

        $this->assertNull(PhoneNumberMatcher::findUniqueMatch('970594302492'));
    }

    public function test_ignores_users_without_a_phone_number(): void
    {
        User::factory()->create(['phone' => null]);
        User::factory()->create(['phone' => '']);
        $user = User::factory()->create(['phone' => '55504444']);

        $match = PhoneNumberMatcher::findUniqueMatch('55504444');

        $this->assertSame($user->id, $match->id);
    }
}
