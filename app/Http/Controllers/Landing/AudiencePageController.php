<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class AudiencePageController extends Controller
{
    /**
     * The route only matches slugs listed in AudiencePages, so every request that reaches here has a page.
     */
    public function show(string $slug): Response
    {
        return Inertia::render('for/show', ['slug' => $slug]);
    }
}
