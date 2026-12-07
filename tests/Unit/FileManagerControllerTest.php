<?php

namespace Tests\Unit;

use App\Http\Controllers\FileManagerController;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FileManagerControllerTest extends UnitTestCase
{
    public function test_create_returns_no_content_response(): void
    {
        $response = (new FileManagerController)->create();

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(204, $response->getStatusCode());
    }

    public function test_update_returns_no_content_response(): void
    {
        $response = (new FileManagerController)->update(Request::create('/', 'PUT'), 1);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(204, $response->getStatusCode());
    }
}
