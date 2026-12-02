<?php

namespace Tests\Unit;

use App\Models\Userdatabase;

class UserdatabaseTest extends UnitTestCase
{
    public function test_legacy_attributes_are_available(): void
    {
        $database = new Userdatabase;
        $database->user_id = 1;
        $database->database_name = 'legacy_database';

        $this->assertSame(1, $database->user_id);
        $this->assertSame('legacy_database', $database->database_name);
    }
}
