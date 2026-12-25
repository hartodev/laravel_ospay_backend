<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Support\Guides;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Halaman Panduan. Terbuka untuk umum, kecuali panduan superadmin. */
class GuideController extends Controller
{
    public function index(Request $request): View
    {
        return view('guides.index', ['guides' => $this->guides($request), 'support' => $this->support()]);
    }

    public function show(Request $request, string $slug): View
    {
        $guides = $this->guides($request);
        abort_unless(isset($guides[$slug]), 404);

        return view('guides.show', ['page' => $guides[$slug], 'guides' => $guides, 'support' => $this->support()]);
    }

    /** @return array<string, \App\Models\ContentPage> */
    private function guides(Request $request): array
    {
        $out = [];

        foreach (Guides::slugsFor($request->user()) as $slug) {
            if ($page = Guides::find($slug)) {
                $out[$slug] = $page;
            }
        }

        return $out;
    }

    /** @return array<string, string|null> */
    private function support(): array
    {
        return (array) (AppSetting::getValue('app.info', [])['support'] ?? []);
    }
}
