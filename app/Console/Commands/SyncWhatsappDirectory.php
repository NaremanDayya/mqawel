<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SyncWhatsappDirectory extends Command
{
    protected $signature = 'whatsapp:sync-directory {--replace : Remove people/projects from the platform that no longer exist here}';

    protected $description = 'Push Mqawel+ people (with phones) and projects to the multi-tenant WhatsApp platform';

    private const PLATFORM_LIMIT = 2000;

    public function handle(): int
    {
        $baseUrl = rtrim((string) config('services.whatsapp_platform.base_url'), '/');
        $apiKey = (string) config('services.whatsapp_platform.api_key');

        if ($baseUrl === '' || $apiKey === '') {
            $this->error('Set WHATSAPP_PLATFORM_BASE_URL and WHATSAPP_PLATFORM_API_KEY first.');

            return self::FAILURE;
        }

        $assignments = ProjectUser::get(['project_id', 'user_id'])->groupBy('user_id');

        $users = User::whereNotNull('phone')->where('phone', '!=', '')->where('is_active', true)->get(['id', 'name', 'phone', 'job_title'])
            ->map(fn (User $user) => [
                'external_id' => (string) $user->id,
                'name' => trim((string) $user->name),
                'phone' => $user->phone,
                'role' => $user->job_title,
                'project_external_ids' => ($assignments[$user->id] ?? collect())->pluck('project_id')->map(fn ($id) => (string) $id)->unique()->values()->all(),
            ])->values();

        $projects = Project::get(['id', 'name', 'number', 'location'])
            ->map(fn (Project $project) => [
                'external_id' => (string) $project->id,
                'name' => trim((string) $project->name),
                'code' => $project->number,
                'location' => $project->location,
            ])->values();

        if ($users->count() > self::PLATFORM_LIMIT || $projects->count() > self::PLATFORM_LIMIT) {
            $this->error('More than '.self::PLATFORM_LIMIT.' people or projects: the platform takes that many per push.');

            return self::FAILURE;
        }

        $response = Http::withToken($apiKey)->acceptJson()->timeout(60)->post($baseUrl.'/api/v1/directory', [
            'replace' => (bool) $this->option('replace'),
            'projects' => $projects->all(),
            'users' => $users->all(),
        ]);

        if ($response->failed()) {
            $this->error('The platform rejected the push: HTTP '.$response->status().' '.$response->body());

            return self::FAILURE;
        }

        $report = $response->json('data');

        $this->info(sprintf(
            'Projects: %d created, %d updated, %d removed. People: %d created, %d updated, %d removed.',
            $report['projects']['created'], $report['projects']['updated'], $report['projects']['removed'],
            $report['users']['created'], $report['users']['updated'], $report['users']['removed'],
        ));

        return self::SUCCESS;
    }
}
