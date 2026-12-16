<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\TechnicalSmokeRun;
use App\Models\VerificationRun;
use Illuminate\Foundation\Application;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Home', [
            'environmentInfo' => [
                'appName' => (string) config('app.name', 'ASVP'),
                'appEnv' => (string) config('app.env', 'local'),
                'phpVersion' => PHP_VERSION,
                'laravelVersion' => Application::VERSION,
                'queueConnection' => (string) config('queue.default', 'database'),
                'dbConnection' => (string) config('database.default', 'pgsql'),
                'evidenceDisk' => (string) config('asvp.evidence_disk', 'evidence'),
                'recentRunCount' => TechnicalSmokeRun::query()->count(),
                'projectCount' => Project::query()->count(),
                'verificationRunCount' => VerificationRun::query()->count(),
            ],
        ]);
    }
}
