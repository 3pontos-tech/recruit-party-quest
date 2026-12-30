<?php

declare(strict_types=1);

use App\Enums\FilamentPanel;
use He4rt\App\Filament\Pages\OnboardingWizard;
use He4rt\App\Livewire\MyProfile\CandidateResumeUpload;
use He4rt\Candidates\Jobs\AiAnalyzeResumeJob;
use He4rt\Users\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

dataset('resume upload pages', [
    'onboarding' => [OnboardingWizard::class, false],
    'my profile' => [CandidateResumeUpload::class, true],
]);

beforeEach(function (): void {
    Queue::fake();
    filament()->setCurrentPanel(FilamentPanel::App->value);
});

function actingAsCandidate(bool $isOnboarded): User
{
    $user = User::factory()->create();
    candidateFor($user, ['is_onboarded' => $isOnboarded]);
    actingAs($user);

    return $user;
}

// As duas views são cópias da view do Filament. Quando o componente Alpine ganha um parâmetro que
// elas não passam, o upload só quebra no navegador, então comparamos com o JS instalado.
it('passes every parameter the Filament upload component expects', function (string $page, bool $isOnboarded): void {
    actingAsCandidate($isOnboarded);

    $javascript = file_get_contents(base_path('vendor/filament/forms/resources/js/components/file-upload.js'));

    preg_match('/function fileUploadFormComponent\(\{(.+?)\}\)/s', $javascript, $signature);
    preg_match_all('/^\s+(\w+),$/m', $signature[1] ?? '', $parameters);

    expect($parameters[1])->toContain('statePath');

    $component = livewire($page)->assertOk();

    foreach ($parameters[1] as $parameter) {
        $component->assertSeeHtml($parameter.': ');
    }
})->with('resume upload pages');

it('points the upload at the cv_file state', function (string $page, bool $isOnboarded): void {
    actingAsCandidate($isOnboarded);

    livewire($page)->assertSeeHtml("statePath: 'data.cv_file'");
})->with('resume upload pages');

it('queues the resume analysis and moves the progress bar when the upload finishes', function (string $page, bool $isOnboarded): void {
    $user = actingAsCandidate($isOnboarded);

    livewire($page)
        ->set('data.cv_file', [UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])
        ->assertHasNoErrors()
        ->assertDispatched('processing');

    Queue::assertPushed(
        AiAnalyzeResumeJob::class,
        fn (AiAnalyzeResumeJob $job): bool => $job->userId === $user->getKey() && $job->persistOnServer === $isOnboarded,
    );
})->with('resume upload pages');
