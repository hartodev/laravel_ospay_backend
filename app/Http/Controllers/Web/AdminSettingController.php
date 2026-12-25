<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\SystemSettings;
use App\Support\TopupSettings;
use Illuminate\Http\Request;

class AdminSettingController extends Controller
{
    public function edit()
    {
        return view('admin.settings.edit', ['s' => SystemSettings::all(), 'topup' => TopupSettings::all(), 'banks' => TopupSettings::banks()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'iak_low_balance' => ['required', 'integer', 'between:0,1000000000'],
            'login_days' => ['required', 'integer', 'between:7,365'],
        ]);
        SystemSettings::save(array_map('intval', $data));

        return redirect()->route('admin.settings.edit')->with('success', 'Pengaturan disimpan.');
    }
}
