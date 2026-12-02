<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Recipe;
use App\Models\Server;
use App\Services\Deployment\DeployerWorkspace;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class DeployerWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = storage_path('framework/testing/deployer-'.uniqid());
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->base);
        parent::tearDown();
    }

    private function workspace(Project $project): DeployerWorkspace
    {
        return new DeployerWorkspace(new Filesystem, $project, $this->base);
    }

    public function test_generates_deploy_file_with_recipes_in_order(): void
    {
        $project = Project::factory()->create();
        $first = Recipe::factory()->create(['body' => "<?php\n// first\n"]);
        $second = Recipe::factory()->create(['body' => "<?php\n// second\n"]);
        $project->syncRecipes([$second->id, $first->id]);

        $workspace = $this->workspace($project)->build();
        $deployFile = file_get_contents($workspace->deployFile());

        $this->assertStringContainsString('namespace Deployer;', $deployFile);
        $this->assertStringContainsString("set('repository', 'git@github.com:example/app.git');", $deployFile);
        $this->assertStringContainsString('// second', file_get_contents($workspace->directory().'/recipe_1.php'));
        $this->assertStringContainsString('// first', file_get_contents($workspace->directory().'/recipe_2.php'));
        $this->assertLessThan(strpos($deployFile, 'recipe_2.php'), strpos($deployFile, 'recipe_1.php'));
    }

    public function test_repository_value_cannot_inject_php_code(): void
    {
        $project = Project::factory()->create([
            'repository' => "x'); file_put_contents('/tmp/pwned', 'owned'); //",
        ]);

        $workspace = $this->workspace($project)->build();

        $lint = new Process([PHP_BINARY, '-l', $workspace->deployFile()]);
        $lint->run();
        $this->assertTrue($lint->isSuccessful(), $lint->getOutput());

        $tokens = token_get_all(file_get_contents($workspace->deployFile()));
        $calls = array_values(array_map(fn ($t) => $t[1], array_filter($tokens, fn ($t) => is_array($t) && $t[0] === T_STRING)));
        $this->assertNotContains('file_put_contents', $calls);
    }

    public function test_ssh_password_is_passed_through_environment_only(): void
    {
        $server = Server::factory()->create([
            'body' => "production:\n  hostname: example.com\n  password: s3cr3t\nstaging:\n  hostname: staging.example.com\n  password: other\n",
        ]);
        $project = Project::factory()->for($server)->create(['stage' => 'production', 'deploy_path' => '/srv/app']);

        $workspace = $this->workspace($project)->build();
        $hosts = Yaml::parseFile($workspace->directory().'/hosts.yaml');

        $this->assertSame('s3cr3t', $workspace->sshPassword());
        $this->assertSame('s3cr3t', $workspace->environment()['SSH_PASSWORD']);
        $this->assertStringStartsWith(base_path('deploy').PATH_SEPARATOR, $workspace->environment()['PATH']);
        foreach (['production', 'staging'] as $alias) {
            $this->assertArrayNotHasKey('password', $hosts['hosts'][$alias]);
            $this->assertSame('/srv/app', $hosts['hosts'][$alias]['deploy_path']);
        }
        foreach (glob($workspace->directory().'/*') as $file) {
            $this->assertStringNotContainsString('s3cr3t', file_get_contents($file));
        }
    }

    public function test_accepts_deployer_hosts_format_and_cleans_up(): void
    {
        $server = Server::factory()->create(['body' => "hosts:\n  production:\n    hostname: example.com\n"]);
        $project = Project::factory()->for($server)->create();

        $workspace = $this->workspace($project)->build();
        $hosts = Yaml::parseFile($workspace->directory().'/hosts.yaml');

        $this->assertSame('example.com', $hosts['hosts']['production']['hostname']);
        $this->assertSame([], $workspace->environment());

        $workspace->cleanup();
        $this->assertDirectoryDoesNotExist($workspace->directory());
    }
}
