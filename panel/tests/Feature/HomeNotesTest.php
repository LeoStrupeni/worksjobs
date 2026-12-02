<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

class HomeNotesTest extends TestCase
{
    public function test_home_checks_notes_in_one_query_and_ignores_deleted_notes()
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('jobs_notes', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('jobs_id');
            $table->softDeletes();
        });

        DB::table('jobs_notes')->insert([
            ['jobs_id' => 1, 'deleted_at' => null],
            ['jobs_id' => 1, 'deleted_at' => null],
            ['jobs_id' => 2, 'deleted_at' => '2026-01-01 00:00:00'],
        ]);

        Auth::shouldReceive('check')->once()->andReturn(true);
        Auth::shouldReceive('user')->once()->andReturn(null);
        Session::put('user', ['is_system_role' => true, 'permissions' => ['jobs' => []]]);

        $jobs = [(object) ['id' => 1], (object) ['id' => 2], (object) ['id' => 3]];
        $noteQueries = 0;
        DB::listen(function ($query) use (&$noteQueries) {
            if (strpos($query->sql, 'jobs_notes') !== false) {
                $noteQueries++;
            }
        });
        DB::swap(\Mockery::mock(DB::getFacadeRoot())->makePartial());
        DB::shouldReceive('select')->once()->andReturn($jobs);

        $view = (new HomeController())->index();

        $this->assertSame(['si', 'no', 'no'], array_column($view->getData()['jobs'], 'getnotes'));
        $this->assertSame(1, $noteQueries);
    }
}
