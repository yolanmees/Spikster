<?php

namespace Tests\Unit;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FileManagerPermissionsTest extends UnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-fm-perm-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web', 0777, true);
        file_put_contents($this->base.'/web/index.php', 'hello');
        chmod($this->base.'/web/index.php', 0600);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_display_mode_is_three_octal_digits(): void
    {
        $this->assertSame('600', FileManager::permissionsFor($this->base.'/web/index.php'));
        $this->assertSame('', FileManager::permissionsFor($this->base.'/web/missing.php'));
    }

    public function test_permissions_can_be_changed_inside_the_site_folder(): void
    {
        $manager = new FileManager($this->base);

        $this->assertTrue($manager->setPermissions($this->base.'/web/index.php', '644'));
        $this->assertSame('644', FileManager::permissionsFor($this->base.'/web/index.php'));
    }

    public function test_invalid_mode_is_rejected(): void
    {
        $manager = new FileManager($this->base);

        $this->assertFalse($manager->setPermissions($this->base.'/web/index.php', '999'));
        $this->assertFalse($manager->setPermissions($this->base.'/web/index.php', '0644'));
        $this->assertSame('600', FileManager::permissionsFor($this->base.'/web/index.php'));
    }

    public function test_site_root_cannot_be_changed(): void
    {
        $manager = new FileManager($this->base);

        $this->assertFalse($manager->setPermissions($this->base.'/web', '777'));
    }

    public function test_paths_outside_the_base_are_denied(): void
    {
        $manager = new FileManager($this->base);

        $this->expectException(HttpException::class);
        $manager->setPermissions('/etc/passwd', '644');
    }
}
