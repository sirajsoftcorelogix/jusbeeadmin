<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Response;
use App\Models\MoodLog;

class MoodMapController extends Controller
{
    public function index(Csrf $csrf): Response
    {
        return $this->view('moods_map.index', [
            'appName' => (string) config('app.name'),
            'baseUrl' => rtrim((string) config('app.url'), '/'),
            'csrfField' => $csrf->field(),
            'moods' => MoodLog::MOODS,
            'suggestions' => MoodLog::SUGGESTIONS,
        ]);
    }
}
