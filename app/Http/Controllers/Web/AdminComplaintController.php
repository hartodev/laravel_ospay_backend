<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Services\ComplaintService;
use Illuminate\Http\Request;

/** Superadmin: membaca, membalas, dan menutup komplain. */
class AdminComplaintController extends Controller
{
    public function __construct(private ComplaintService $service) {}

    public function index(Request $request)
    {
        $status = (string) $request->query('status', 'open');
        $status = isset(Complaint::STATUSES[$status]) || $status === 'all' ? $status : 'open';
        $q = trim((string) $request->query('q'));

        $rows = Complaint::query()->with(['user', 'transaction.product'])
            ->when($status !== 'all', fn ($w) => $w->where('status', $status))
            ->when($q !== '', function ($w) use ($q) {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $w->where(fn ($x) => $x
                    ->whereHas('transaction', fn ($t) => $t->where('ref_id', 'like', $like)->orWhere('customer_id', 'like', $like))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            // Yang menunggu paling lama tampil paling atas.
            ->orderBy('last_reply_at', $status === 'open' ? 'asc' : 'desc')
            ->paginate(20)->withQueryString();

        return view('admin.complaints.index', [
            'rows' => $rows,
            'status' => $status,
            'q' => $q,
            'counts' => Complaint::query()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function show(Complaint $complaint)
    {
        return view('admin.complaints.show', ['c' => $complaint->load(['messages', 'user.parentAgent', 'transaction.product'])]);
    }

    public function reply(Request $request, Complaint $complaint)
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:2', 'max:2000']], [
            'message.required' => 'Tulis balasannya dulu.',
        ]);
        $this->service->reply($complaint, $request->user(), $data['message'], true);

        if ($request->boolean('close')) {
            $this->service->close($complaint);
        }

        return redirect()->route('admin.complaints.show', $complaint)
            ->with('success', $request->boolean('close') ? 'Balasan terkirim dan komplain ditutup.' : 'Balasan terkirim.');
    }

    public function close(Complaint $complaint)
    {
        return $this->service->close($complaint)
            ? redirect()->route('admin.complaints.index')->with('success', 'Komplain ditutup.')
            : back()->with('error', 'Komplain ini sudah ditutup.');
    }
}
