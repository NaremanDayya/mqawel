<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\File;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Actions arriving from the multi-tenant WhatsApp platform. Runs against the real dev
 * database inside a rolled-back transaction, like the rest of this suite.
 */
class WhatsappPlatformActionTest extends TestCase
{
    private const SECRET = 'test-callback-secret';

    private Project $project;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();

        config(['services.whatsapp_platform.callback_secret' => self::SECRET]);

        $company = Company::create(['name' => 'Platform Test Co '.uniqid()]);
        $this->project = Project::create(['company_id' => $company->id, 'name' => 'مشروع المنصة', 'completion_percentage' => 10]);
        $this->user = User::factory()->create(['company_id' => $company->id]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function payload(string $key, array $params = [], array $overrides = []): array
    {
        return [
            'event' => 'action.requested',
            'action' => ['key' => $key, 'params' => (object) $params],
            'company' => ['id' => 1],
            'message' => [...[
                'project_external_id' => (string) $this->project->id,
                'user_external_id' => (string) $this->user->id,
                'received_at' => now()->toIso8601String(),
                'media_url' => null,
            ], ...$overrides],
        ];
    }

    private function send(array $payload, ?int $timestamp = null, ?string $secret = null): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $timestamp ??= time();
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret ?? self::SECRET);

        return $this->call('POST', '/api/whatsapp-platform/actions', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PLATFORM_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_PLATFORM_SIGNATURE' => $signature,
        ], $body);
    }

    public function test_a_signed_update_progress_action_changes_the_project(): void
    {
        $this->send($this->payload('update_progress', ['percentage' => 60]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('result.after', 60);

        $this->assertSame(60, (int) $this->project->fresh()->completion_percentage);
    }

    public function test_requests_with_a_bad_signature_a_stale_timestamp_or_no_secret_are_refused(): void
    {
        $payload = $this->payload('update_progress', ['percentage' => 99]);

        $this->send($payload, secret: 'wrong-secret')->assertUnauthorized();
        $this->send($payload, timestamp: time() - 3600)->assertUnauthorized();

        config(['services.whatsapp_platform.callback_secret' => '']);
        $this->send($payload)->assertUnauthorized();

        $this->assertSame(10, (int) $this->project->fresh()->completion_percentage);
    }

    public function test_the_same_signed_request_cannot_be_replayed(): void
    {
        $payload = $this->payload('update_progress', ['percentage' => 40]);
        $timestamp = time();

        $this->send($payload, $timestamp)->assertOk();
        $this->send($payload, $timestamp)->assertStatus(409)->assertJsonPath('error', 'replayed');
    }

    public function test_a_person_cannot_act_on_another_companys_project(): void
    {
        $other = User::factory()->create(['company_id' => Company::create(['name' => 'Other Co '.uniqid()])->id]);

        $this->send($this->payload('update_progress', ['percentage' => 80], ['user_external_id' => (string) $other->id]))
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error', 'user_project_mismatch');

        $this->assertSame(10, (int) $this->project->fresh()->completion_percentage);
    }

    public function test_an_unknown_project_is_reported_not_guessed(): void
    {
        $this->send($this->payload('update_progress', ['percentage' => 80], ['project_external_id' => '99999999']))
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('error', 'no_project');
    }

    public function test_attach_file_downloads_the_photo_from_the_platform_link(): void
    {
        Storage::fake('public');
        Http::fake(['platform.test/*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png'])]);

        $this->send($this->payload('attach_file', [], ['media_url' => 'https://platform.test/media/1?signature=x']))
            ->assertOk()->assertJsonPath('ok', true);

        $file = File::where('parent_table', 'projects')->where('parent_id', $this->project->id)->firstOrFail();

        Storage::disk('public')->assertExists($file->file);
        $this->assertStringEndsWith('.png', $file->file);
    }

    public function test_attach_file_fails_cleanly_when_the_photo_cannot_be_fetched(): void
    {
        Http::fake(['platform.test/*' => Http::response('gone', 404)]);

        $this->send($this->payload('attach_file', [], ['media_url' => 'https://platform.test/media/1?signature=x']))
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('error', 'media_unavailable');
    }

    public function test_an_unknown_action_is_rejected(): void
    {
        $this->send($this->payload('delete_everything'))->assertOk()->assertJsonPath('ok', false)->assertJsonPath('error', 'unknown_action');
    }
}
