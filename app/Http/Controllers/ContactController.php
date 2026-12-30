<?php

namespace App\Http\Controllers;

use App\Services\Seo\PageMetaFactory;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function __construct(
        private readonly PageMetaFactory $meta,
    ) {}

    public function __invoke(): Response
    {
        return Inertia::render('Contact/Show')
            ->withViewData(['meta' => $this->meta->forContact()]);
    }
}
