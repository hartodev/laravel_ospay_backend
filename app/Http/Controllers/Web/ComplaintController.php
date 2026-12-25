<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Transactions;
use App\Services\ComplaintService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Komplain milik pelanggan dan agen, untuk web dan aplikasi. */
class ComplaintController extends Controller
{
    private const BODY = ['required', 'string', 'min:5', 'max:1000'];

    private const MESSAGES = [
        'message.required' => 'Tulis dulu isi komplainnya.',
        'message.min' => 'Isi komplain terlalu pendek.',
        'message.max' => 'Isi komplain paling panjang 1.000 huruf.',
        'category.*' => 'Pilih jenis masalahnya.',
    ];

    public function __construct(private ComplaintService $service) {}

    public function index(Request $request)
    {
        $rows = Complaint::query()->with('transaction.product')
            ->where('user_id', $request->user()->id)
            ->latest('last_reply_at')->paginate(15)->withQueryString();

        if ($request->is('api/*')) {
            return response()->json([
                'categories' => Complaint::CATEGORIES,
                'data' => $rows->getCollection()->map(fn (Complaint $c) => $c->toApi())->all(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
            ]);
        }

        return view('complaints.index', ['rows' => $rows]);
    }

    public function show(Request $request, Complaint $complaint)
    {
        $this->own($request, $complaint);
        $complaint->load(['messages', 'transaction.product']);

        return $request->is('api/*')
            ? response()->json($complaint->toApi(true))
            : view('complaints.show', ['c' => $complaint]);
    }

    public function store(Request $request, Transactions $transaction)
    {
        abort_if($transaction->user_id !== $request->user()->id, 403);

        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Complaint::CATEGORIES))],
            'message' => self::BODY,
        ], self::MESSAGES);

        $complaint = $this->service->open($request->user(), $transaction, $data['category'], $data['message']);

        return $request->is('api/*')
            ? response()->json($complaint->load(['messages', 'transaction.product'])->toApi(true), 201)
            : redirect()->route('complaints.show', $complaint)->with('success', 'Komplain terkirim. Balasan admin muncul di halaman ini.');
    }

    public function reply(Request $request, Complaint $complaint)
    {
        $this->own($request, $complaint);
        $data = $request->validate(['message' => self::BODY], self::MESSAGES);
        $complaint = $this->service->reply($complaint, $request->user(), $data['message'], false);

        return $request->is('api/*')
            ? response()->json($complaint->load(['messages', 'transaction.product'])->toApi(true))
            : redirect()->route('complaints.show', $complaint)->with('success', 'Pesan terkirim.');
    }

    private function own(Request $request, Complaint $complaint): void
    {
        abort_if((int) $complaint->user_id !== (int) $request->user()->id, 403);
    }
}
