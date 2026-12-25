<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ReconIssue;
use App\Services\ReconciliationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class AdminReconController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status') === 'selesai' ? 'selesai' : 'open';

        return view('admin.recon.index', [
            'status' => $status,
            'rows' => ReconIssue::query()->when($status === 'open', fn ($q) => $q->where('status', 'open'), fn ($q) => $q->where('status', '!=', 'open'))
                ->latest('updated_at')->paginate(30)->withQueryString(),
            'last' => Cache::get(ReconciliationService::LAST),
        ]);
    }

    public function run(Request $request)
    {
        $data = $request->validate(['days' => ['required', 'integer', 'between:1,31']]);
        Artisan::queue('ospay:rekon', ['--days' => (int) $data['days']]);

        return back()->with('success', 'Pemeriksaan dimulai. Muat ulang halaman ini beberapa menit lagi.');
    }

    public function done(Request $request, ReconIssue $issue)
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:300']], ['note.*' => 'Tulis hasil pemeriksaannya, minimal 5 huruf.']);

        if ($issue->status !== 'open') {
            return back()->with('error', 'Temuan ini sudah ditutup.');
        }

        $issue->update(['status' => 'done', 'note' => trim($data['note']), 'resolved_by' => $request->user()->id, 'resolved_at' => now()]);

        return back()->with('success', 'Temuan ditandai selesai.');
    }
}
