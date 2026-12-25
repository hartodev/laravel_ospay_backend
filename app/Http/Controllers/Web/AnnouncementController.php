<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Jobs\SendAnnouncement;
use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    public function index()
    {
        $count = [];

        foreach (array_keys(Announcement::AUDIENCES) as $a) {
            $count[$a] = SendAnnouncement::recipients($a)->count();
        }

        return view('admin.announcements.index', ['rows' => Announcement::with('author')->latest('id')->paginate(15), 'count' => $count]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:300'],
            'audience' => ['required', Rule::in(array_keys(Announcement::AUDIENCES))],
        ], ['title.required' => 'Judul wajib diisi.', 'body.required' => 'Isi pengumuman wajib diisi.']);

        // Tombol yang ditekan dua kali tidak mengirim dua kali.
        if (Announcement::where($data)->where('created_at', '>=', now()->subMinutes(5))->exists()) {
            return back()->with('error', 'Pengumuman yang sama baru saja dikirim.');
        }

        $n = SendAnnouncement::recipients($data['audience'])->count();
        $row = Announcement::create($data + ['created_by' => $request->user()->id, 'devices' => $n]);
        SendAnnouncement::dispatch($row->id);

        return redirect()->route('admin.announcements.index')->with('success', "Pengumuman dikirim ke {$n} pengguna yang memakai aplikasi, dan tampil di Beranda web.");
    }

    /** Menarik dari Beranda. Notifikasi yang sudah masuk HP tidak bisa ditarik. */
    public function destroy(Announcement $announcement)
    {
        $announcement->delete();

        return back()->with('success', 'Pengumuman dihapus dari Beranda.');
    }

    /** Aplikasi: pengumuman 30 hari terakhir. */
    public function api(Request $request)
    {
        return response()->json(['data' => Announcement::for($request->user())->where('created_at', '>=', now()->subDays(30))->latest('id')->limit(20)->get()]);
    }
}
