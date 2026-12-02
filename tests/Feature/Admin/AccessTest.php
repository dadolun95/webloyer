<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\MailSettings;
use App\Filament\Resources\Projects\Pages\ViewDeployment;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Recipes\RecipeResource;
use App\Filament\Resources\Servers\ServerResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/admin');
        $this->get('/admin/projects')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
    }

    public function test_users_without_roles_cannot_access_the_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_administrator_can_open_every_page(): void
    {
        $project = Project::factory()->create();
        $deployment = Deployment::query()->create([
            'project_id' => $project->id, 'number' => 1, 'task' => 'deploy', 'user_id' => 1,
            'status' => 0, 'message' => "\e[32mdone\e[0m <b>bold</b>",
        ]);
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin);

        $this->get('/admin')->assertOk();
        $this->get(ProjectResource::getUrl())->assertOk()->assertSee($project->name);
        $this->get(ProjectResource::getUrl('create'))->assertOk();
        $this->get(ProjectResource::getUrl('view', ['record' => $project]))->assertOk();
        $this->get(ProjectResource::getUrl('edit', ['record' => $project]))->assertOk();
        $this->get(ViewDeployment::getUrl(['record' => $project, 'number' => 1]))
            ->assertOk()
            ->assertSee('done')
            ->assertSee('&lt;b&gt;bold&lt;/b&gt;', false)
            ->assertDontSee('<b>bold</b>', false);
        $this->get(ViewDeployment::getUrl(['record' => $project, 'number' => 99]))->assertNotFound();
        $this->get(RecipeResource::getUrl())->assertOk();
        $this->get(ServerResource::getUrl())->assertOk();
        $this->get(UserResource::getUrl())->assertOk();
        $this->get(UserResource::getUrl('edit', ['record' => $admin]))->assertOk();
        $this->get(MailSettings::getUrl())->assertOk();
        $this->get('/admin/profile')->assertOk();
    }

    public function test_developer_permissions(): void
    {
        $project = Project::factory()->create();
        $this->actingAs(User::factory()->developer()->create());

        $this->get(ProjectResource::getUrl('create'))->assertOk();
        $this->get(ProjectResource::getUrl('edit', ['record' => $project]))->assertOk();
        $this->get(RecipeResource::getUrl('create'))->assertOk();
        $this->get(ServerResource::getUrl('create'))->assertOk();
        $this->get(UserResource::getUrl())->assertForbidden();
        $this->get(MailSettings::getUrl())->assertForbidden();
    }

    public function test_moderator_permissions(): void
    {
        $project = Project::factory()->create();
        $this->actingAs(User::factory()->moderator()->create());

        $this->get(ProjectResource::getUrl())->assertOk();
        $this->get(ProjectResource::getUrl('view', ['record' => $project]))->assertOk();
        $this->get(ProjectResource::getUrl('create'))->assertForbidden();
        $this->get(ProjectResource::getUrl('edit', ['record' => $project]))->assertForbidden();
        $this->get(RecipeResource::getUrl())->assertOk();
        $this->get(RecipeResource::getUrl('create'))->assertForbidden();
        $this->get(ServerResource::getUrl('create'))->assertForbidden();
        $this->get(UserResource::getUrl())->assertForbidden();
        $this->get(MailSettings::getUrl())->assertForbidden();
    }

    public function test_theme_toggle_is_in_the_topbar_before_the_search_and_follows_the_system_by_default(): void
    {
        Project::factory()->create();
        $this->actingAs(User::factory()->administrator()->create());

        $html = $this->get('/admin')->assertOk()->getContent();

        $toggle = strpos($html, 'webloyer-theme-toggle"');
        $search = strpos($html, 'fi-global-search');
        $this->assertNotFalse($toggle);
        $this->assertNotFalse($search);
        $this->assertLessThan($search, $toggle);
        $this->assertStringContainsString("|| 'system'", $html);
        $this->assertStringContainsString('html:not(.dark) body.fi-body', $html);
    }
}
