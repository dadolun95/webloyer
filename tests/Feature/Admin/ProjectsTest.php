<?php

namespace Tests\Feature\Admin;

use App\Enums\DeploymentStatus;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ViewDeployment;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\DeploymentsRelationManager;
use App\Jobs\RunDeployment;
use App\Models\Project;
use App\Models\Recipe;
use App\Models\Server;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
    }

    public function test_create_project_with_ordered_recipes(): void
    {
        $this->actingAs(User::factory()->developer()->create());
        $server = Server::factory()->create();
        [$a, $b] = Recipe::factory()->count(2)->create();
        $undo = Repeater::fake();

        Livewire::test(CreateProject::class)
            ->fillForm([
                'name' => 'Shop',
                'stage' => 'main',
                'repository' => 'git@github.com:acme/shop.git',
                'server_id' => $server->id,
                'deploy_path' => '/srv/shop',
                'recipe_ids' => [['recipe_id' => $b->id], ['recipe_id' => $a->id]],
                'days_to_keep_deployments' => 30,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $undo();
        $project = Project::query()->where('name', 'Shop')->firstOrFail();
        $this->assertSame('/srv/shop', $project->deploy_path);
        $this->assertSame([$b->id, $a->id], $project->recipes()->pluck('recipes.id')->all());
        $this->assertSame(0, $project->maxDeployment()->value('number'));
    }

    public function test_create_project_validation(): void
    {
        $this->actingAs(User::factory()->administrator()->create());

        Livewire::test(CreateProject::class)
            ->fillForm(['name' => '', 'email_notification_recipient' => 'not-an-email', 'recipe_ids' => []])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required', 'stage' => 'required', 'repository' => 'required', 'server_id' => 'required', 'email_notification_recipient']);
    }

    public function test_edit_project_keeps_recipes_and_settings(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin);
        [$a, $b, $c] = Recipe::factory()->count(3)->create();
        $project = Project::factory()->create(['deploy_path' => '/old']);
        $project->syncRecipes([$a->id, $b->id]);
        $undo = Repeater::fake();

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->assertFormSet(['deploy_path' => '/old'])
            ->assertFormSet(function (array $state) use ($a, $b) {
                $this->assertSame([$a->id, $b->id], array_column(array_values($state['recipe_ids']), 'recipe_id'));

                return [];
            })
            ->fillForm(['deploy_path' => '/new', 'recipe_ids' => [['recipe_id' => $c->id], ['recipe_id' => $a->id]], 'github_webhook_secret' => 'gh-secret', 'github_webhook_user_id' => $admin->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $undo();
        $project->refresh();
        $this->assertSame('/new', $project->deploy_path);
        $this->assertSame('gh-secret', $project->github_webhook_secret);
        $this->assertSame([$c->id, $a->id], $project->recipes()->pluck('recipes.id')->all());
    }

    public function test_deploy_actions_queue_deployments(): void
    {
        $user = User::factory()->moderator()->create();
        $this->actingAs($user);
        $project = Project::factory()->create();

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->callAction('deploy')
            ->assertNotified();

        Livewire::test(DeploymentsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->assertCanSeeTableRecords($project->deployments()->get())
            ->callAction(TestAction::make('rollback')->table());

        $this->assertSame(['deploy', 'rollback'], $project->deployments()->orderBy('number')->pluck('task')->all());
        $this->assertSame([$user->id], $project->deployments()->distinct()->pluck('user_id')->all());
        Bus::assertDispatchedTimes(RunDeployment::class, 2);
    }

    public function test_abort_deployment_from_log_page(): void
    {
        $this->actingAs(User::factory()->developer()->create());
        $project = Project::factory()->create();
        $deployment = $project->deployments()->create(['number' => 1, 'task' => 'deploy', 'user_id' => 1]);

        Livewire::test(ViewDeployment::class, ['record' => $project->getRouteKey(), 'number' => 1])
            ->assertSee('Waiting for output')
            ->callAction('abort')
            ->assertNotified();

        $this->assertSame(DeploymentStatus::Canceled, $deployment->fresh()->getStatus());
    }

    public function test_users_without_deployment_permission_cannot_deploy(): void
    {
        $project = Project::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->get(ViewDeployment::getUrl(['record' => $project, 'number' => 1]))->assertForbidden();
    }
}
