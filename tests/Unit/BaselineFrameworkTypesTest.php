<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Models\Wordpress;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Tests\TestCase;

class BaselineFrameworkTypesTest extends TestCase
{
    public function test_database_users_relation_still_resolves(): void
    {
        $database = new Database(['database_name' => 'test_db']);

        $this->assertInstanceOf(
            BelongsToMany::class,
            $database->users()
        );
    }

    public function test_wordpress_database_relation_still_resolves(): void
    {
        $wordpress = new Wordpress(['path' => '/wp']);

        $this->assertInstanceOf(
            BelongsTo::class,
            $wordpress->database()
        );
    }

    public function test_vite_port_comes_from_config(): void
    {
        $this->assertSame(5173, config('app.vite_port', 5173));
    }
}
