<?php

use App\Http\Controllers\Web\AdminAgentController;
use App\Http\Controllers\Web\AdminBrandingController;
use App\Http\Controllers\Web\AdminCommissionController;
use App\Http\Controllers\Web\AdminContentController;
use App\Http\Controllers\Web\AdminProductController;
use App\Http\Controllers\Web\AdminRefundController;
use App\Http\Controllers\Web\AgentController;
use App\Http\Controllers\Web\Auth\PortalController;
use App\Http\Controllers\Web\Auth\PasswordResetController;
use App\Http\Controllers\Web\Auth\StoreRegisterController;
use App\Http\Controllers\Web\Auth\TenantAuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DepositController;
use App\Http\Controllers\Web\GuestCheckoutController;
use App\Http\Controllers\Web\ProductController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\TransactionController;
use App\Http\Controllers\Web\WalletController;
use App\Http\Middleware\WebCheckRole;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Web\AppThemeController as WebAppThemeController;


/*
|--------------------------------------------------------------------------
| Web Routes (Blade + session)
|--------------------------------------------------------------------------
|
| Login memakai session (guard "web"). Group terautentikasi memakai
| middleware auth:sanctum: Sanctum otomatis menerima session web, jadi
| token API (mobile) dan session web memakai user table yang sama.
|
| Callback Midtrans & IAK ada di routes/api.php (publik, tanpa CSRF).
|
*/

/*
|--------------------------------------------------------------------------
| MULTI-TOKO (TENANCY_MODE = path | subdomain)
|--------------------------------------------------------------------------
|
| Domain utama  (TENANCY_MAIN_DOMAIN)  : landing, beli tanpa login, portal
|                                         login, daftar toko, login superadmin.
| Halaman toko  : mode path      -> domain-utama/{toko}/login, /register
|                 mode subdomain -> {toko}.domain-utama/login, /register
| Dashboard dst : tanpa kode toko di URL. Hak akses ditentukan oleh akun
|                 (ResolveTenant + EnsureHostMatchesUser), bukan oleh URL.
|
| Route halaman toko mode path didaftarkan PALING BAWAH file ini, supaya
| route tetap seperti /login, /dashboard, /admin/... selalu menang.
|
*/

$mainDomain = config('tenancy.main_domain');

// Alamat lama panel konten; panel kini ada di dalam dashboard superadmin.
Route::redirect('/admin/content', '/admin/konten');

/*
|--------------------------------------------------------------------------
| DOMAIN UTAMA
|--------------------------------------------------------------------------
*/
Route::domain($mainDomain)->group(function () {

    Route::get('/', fn () => view('landing', ['prices' => \App\Support\LandingPrices::get()]))->name('home');

    /*
    | PEMBELIAN TAMU (tanpa login)
    |
    | Pembeli umum membeli dari landing page, bayar QRIS, lalu memantau pesanan
    | memakai KODE TRANSAKSI (ref_id). Semua transaksi dimiliki akun sistem
    | "Tamu". Untuk pembelian rutin, halaman memandu pembeli mendaftar.
    */
    Route::get('/beli', [GuestCheckoutController::class, 'catalog'])->name('guest.catalog');
    Route::get('/beli/{product}', [GuestCheckoutController::class, 'product'])
        ->where('product', '[A-Za-z0-9._\-]+')->name('guest.product');
    Route::post('/beli/{product}', [GuestCheckoutController::class, 'store'])
        ->where('product', '[A-Za-z0-9._\-]+')->middleware('throttle:10,1')->name('guest.store');

    // Alamat hapus akun untuk formulir Google Play.
    Route::view('/hapus-akun', 'guest.delete-account')->name('account.delete-info');

    Route::get('/panduan', [\App\Http\Controllers\Web\GuideController::class, 'index'])->name('guide.index');
    Route::get('/panduan/{slug}', [\App\Http\Controllers\Web\GuideController::class, 'show'])
        ->where('slug', '[a-z\-]+')->name('guide.show');

    Route::get('/lacak', [GuestCheckoutController::class, 'track'])->name('guest.track');
    Route::post('/lacak', [GuestCheckoutController::class, 'lookup'])->middleware('throttle:20,1')->name('guest.lookup');
    Route::get('/lacak/{code}', [GuestCheckoutController::class, 'status'])
        ->where('code', '[A-Za-z0-9\-]+')->middleware('throttle:60,1')->name('guest.status');
    Route::post('/lacak/{code}/cek', [GuestCheckoutController::class, 'refresh'])
        ->where('code', '[A-Za-z0-9\-]+')->middleware('throttle:12,1')->name('guest.refresh');

    Route::middleware('guest')->group(function () {
        // Gerbang "cari toko": isi subdomain -> diarahkan ke login toko.
        // Login langsung (semua peran: superadmin, agen, pelanggan) tanpa subdomain.
        Route::get('/login', [PortalController::class, 'show'])->name('login');
        Route::post('/login', [PortalController::class, 'login'])
            ->middleware('throttle:login')->name('login.store');

        // Superadmin dengan 2FA: password dulu, lalu kode dari HP.
        Route::get('/login/kode', [\App\Http\Controllers\Web\TwoFactorController::class, 'challenge'])->name('login.2fa');
        Route::post('/login/kode', [\App\Http\Controllers\Web\TwoFactorController::class, 'verify'])->middleware('throttle:10,1,kode2fa')->name('login.2fa.verify');

        // Jalur opsional "cari toko": isi subdomain -> halaman login toko.
        Route::post('/login/toko', [PortalController::class, 'redirectToStore'])
            ->middleware('throttle:login')->name('login.go');

        // Daftar toko baru (= daftar agen, menunggu persetujuan superadmin).
        Route::get('/daftar', [StoreRegisterController::class, 'create'])->name('register-agen');
        Route::post('/daftar', [StoreRegisterController::class, 'store'])
            ->middleware('throttle:register')->name('register-agen.store');
        Route::redirect('/register-agen', '/daftar');

        // Daftar user umum (tanpa agen). Pelanggan sebuah toko mendaftar
        // lewat halaman toko agennya (tokoabc.ospay.test/register).
        Route::get('/register', [PortalController::class, 'showRegister'])->name('register');
        Route::post('/register', [PortalController::class, 'register'])
            ->middleware('throttle:register')->name('register.store');

        // Superadmin tidak punya halaman login sendiri lagi: masuk lewat /login.
        // Alamat lama tetap dialihkan supaya bookmark tidak rusak.
        Route::redirect('/superadmin/login', '/login')->name('superadmin.login');

        // Lupa password lewat email
        Route::get('/lupa-password', [PasswordResetController::class, 'showForgot'])->name('password.request');
        Route::post('/lupa-password', [PasswordResetController::class, 'sendLinkWeb'])
            ->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])
            ->middleware('throttle:10,1')->name('password.update');
    });
});

/*
|--------------------------------------------------------------------------
| SUBDOMAIN TOKO  ({toko}.domain-utama)  -- hanya TENANCY_MODE=subdomain
|--------------------------------------------------------------------------
*/
if (! Tenancy::isPathMode()) {
    Route::domain('{tenant}.' . $mainDomain)->middleware('tenant')->group(function () {

        // Serah-terima login dari domain utama (link bertanda tangan, sekali pakai).
        Route::get('/sso', [TenantAuthController::class, 'sso'])
            ->middleware('signed')->name('tenant.sso');

        Route::get('/', fn() => auth()->check()
            ? redirect()->route('dashboard')
            : redirect()->route('tenant.login'))->name('tenant.home');

        Route::middleware('guest')->group(function () {
            Route::get('/login', [TenantAuthController::class, 'showLogin'])->name('tenant.login');
            Route::post('/login', [TenantAuthController::class, 'login'])
                ->middleware('throttle:login')->name('tenant.login.store');

            Route::get('/register', [TenantAuthController::class, 'showRegister'])->name('tenant.register');
            Route::post('/register', [TenantAuthController::class, 'register'])
                ->middleware('throttle:register')->name('tenant.register.store');
        });
    });
}

/*
|--------------------------------------------------------------------------
| AUTHENTICATED (semua role aktif)
|--------------------------------------------------------------------------
*/
Route::middleware(['tenant', 'auth:sanctum', \Laravel\Sanctum\Http\Middleware\AuthenticateSession::class, 'tenant.member', WebCheckRole::class.':superadmin,agen,user'])->group(function () {

    Route::post('/logout', [TenantAuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'changePassword'])->name('profile.password');

    /*
    |----------------------------------------------------------------------
    | USER + AGEN: katalog produk & transaksi
    |----------------------------------------------------------------------
    */
    Route::middleware(WebCheckRole::class.':agen,user')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/tagihan', [\App\Http\Controllers\Web\PascaController::class, 'index'])->name('pasca.index');
        Route::post('/tagihan/cek', [\App\Http\Controllers\Web\PascaController::class, 'inquiry'])->middleware('throttle:20,1')->name('pasca.inquiry');
        Route::post('/tagihan/bayar', [\App\Http\Controllers\Web\PascaController::class, 'checkout'])->middleware(['throttle:10,1', \App\Http\Middleware\RequireAgentPin::class])->name('pasca.checkout');
        Route::get('/tagihan/{uuid}', [\App\Http\Controllers\Web\PascaController::class, 'bill'])->where('uuid', '[0-9a-fA-F\-]{36}')->name('pasca.bill');

        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/create', [TransactionController::class, 'create'])->name('transactions.create');
        Route::post('/transactions', [TransactionController::class, 'store'])->middleware(['throttle:20,1,beli', \App\Http\Middleware\RequireAgentPin::class])->name('transactions.store');
        Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
        Route::post('/transactions/{transaction}/refresh', [TransactionController::class, 'refresh'])->name('transactions.refresh');

        Route::get('/transactions/{transaction}/struk', [\App\Http\Controllers\Web\ReceiptController::class, 'show'])->name('transactions.receipt');
        Route::put('/transactions/{transaction}/struk', [\App\Http\Controllers\Web\ReceiptController::class, 'price'])->name('transactions.receipt.price');

        Route::get('/komplain', [\App\Http\Controllers\Web\ComplaintController::class, 'index'])->name('complaints.index');
        Route::get('/komplain/{complaint}', [\App\Http\Controllers\Web\ComplaintController::class, 'show'])->name('complaints.show');
        Route::post('/transactions/{transaction}/komplain', [\App\Http\Controllers\Web\ComplaintController::class, 'store'])->middleware('throttle:5,1,komplain')->name('complaints.store');
        Route::post('/komplain/{complaint}/balas', [\App\Http\Controllers\Web\ComplaintController::class, 'reply'])->middleware('throttle:10,1,balas')->name('complaints.reply');

        Route::get('/favorit', [\App\Http\Controllers\Web\FavoriteController::class, 'index'])->name('favorites.index');
        Route::post('/favorit', [\App\Http\Controllers\Web\FavoriteController::class, 'store'])->middleware('throttle:30,1,favorit')->name('favorites.store');
        Route::delete('/favorit/{favorite}', [\App\Http\Controllers\Web\FavoriteController::class, 'destroy'])->name('favorites.destroy');

        Route::get('/profile/hapus', [\App\Http\Controllers\Web\AccountClosureController::class, 'show'])->name('profile.close');
        Route::delete('/profile/hapus', [\App\Http\Controllers\Web\AccountClosureController::class, 'destroy'])->middleware('throttle:5,1,tutup')->name('profile.close.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | AGEN ONLY  (/agen/...)
    |----------------------------------------------------------------------
    */
    Route::middleware(WebCheckRole::class.':agen')->prefix('agen')->name('agen.')->group(function () {
        Route::get('/wallet', [WalletController::class, 'show'])->name('wallet');
        Route::get('/pin', [\App\Http\Controllers\Web\PinController::class, 'edit'])->name('pin.edit');
        Route::put('/pin', [\App\Http\Controllers\Web\PinController::class, 'update'])->middleware('throttle:10,1,pin')->name('pin.update');
        Route::post('/pin/code', [\App\Http\Controllers\Web\PinController::class, 'sendCode'])->middleware('throttle:5,1,pinkode')->name('pin.code');

        Route::get('/deposits', [DepositController::class, 'index'])->name('deposits.index');
        Route::get('/deposits/create', [DepositController::class, 'create'])->name('deposits.create');
        Route::post('/deposits', [DepositController::class, 'store'])->middleware('throttle:10,1,topup')->name('deposits.store');
        Route::get('/deposits/{deposit}', [DepositController::class, 'show'])->name('deposits.show');

        Route::get('/sub-users', [AgentController::class, 'subUsers'])->name('sub-users.index');
        Route::get('/sub-users/create', [AgentController::class, 'createSubUser'])->name('sub-users.create');
        Route::post('/sub-users', [AgentController::class, 'storeSubUser'])->name('sub-users.store');

        Route::get('/commissions', [AgentController::class, 'commissions'])->name('commissions');
    });

    /*
    |----------------------------------------------------------------------
    | SUPERADMIN ONLY  (/admin/...)
    |----------------------------------------------------------------------
    */
    Route::middleware([WebCheckRole::class.':superadmin', \App\Http\Middleware\LogAdminAction::class, \App\Http\Middleware\CheckAdminScope::class])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/keamanan', [\App\Http\Controllers\Web\TwoFactorController::class, 'show'])->name('security.show');
        Route::post('/keamanan', [\App\Http\Controllers\Web\TwoFactorController::class, 'enable'])->middleware('throttle:10,1,2fa')->name('security.enable');
        Route::delete('/keamanan', [\App\Http\Controllers\Web\TwoFactorController::class, 'disable'])->middleware('throttle:10,1,2fa')->name('security.disable');

        Route::get('/tim', [\App\Http\Controllers\Web\AdminTeamController::class, 'index'])->name('admins.index');
        Route::post('/tim', [\App\Http\Controllers\Web\AdminTeamController::class, 'store'])->middleware('throttle:10,1,tim')->name('admins.store');
        Route::put('/tim/{user}', [\App\Http\Controllers\Web\AdminTeamController::class, 'update'])->middleware('throttle:10,1,tim')->name('admins.update');

        Route::get('/pengaturan', [\App\Http\Controllers\Web\AdminSettingController::class, 'edit'])->name('settings.edit');
        Route::put('/pengaturan', [\App\Http\Controllers\Web\AdminSettingController::class, 'update'])->name('settings.update');

        Route::get('/pengumuman', [\App\Http\Controllers\Web\AnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/pengumuman', [\App\Http\Controllers\Web\AnnouncementController::class, 'store'])->middleware('throttle:5,1,umum')->name('announcements.store');
        Route::delete('/pengumuman/{announcement}', [\App\Http\Controllers\Web\AnnouncementController::class, 'destroy'])->name('announcements.destroy');

        Route::get('/rekonsiliasi', [\App\Http\Controllers\Web\AdminReconController::class, 'index'])->name('recon.index');
        Route::post('/rekonsiliasi', [\App\Http\Controllers\Web\AdminReconController::class, 'run'])->middleware('throttle:3,1,rekon')->name('recon.run');
        Route::post('/rekonsiliasi/{issue}/selesai', [\App\Http\Controllers\Web\AdminReconController::class, 'done'])->name('recon.done');
        Route::get('/agents', [AdminAgentController::class, 'index'])->name('agents.index');
        Route::get('/transactions', [\App\Http\Controllers\Web\AdminTransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/{transaction}', [\App\Http\Controllers\Web\AdminTransactionController::class, 'show'])->name('transactions.show');
        Route::post('/transactions/{transaction}/refresh', [\App\Http\Controllers\Web\AdminTransactionController::class, 'refresh'])->middleware('throttle:30,1,cek')->name('transactions.refresh');
        Route::get('/deposits', [\App\Http\Controllers\Web\AdminDepositController::class, 'index'])->name('deposits.index');
        Route::post('/deposits/{deposit}/refresh', [\App\Http\Controllers\Web\AdminDepositController::class, 'refresh'])->middleware('throttle:30,1,cek')->name('deposits.refresh');
        Route::get('/customers', [\App\Http\Controllers\Web\AdminCustomerController::class, 'index'])->name('customers.index');
        Route::post('/customers/{user}/block', [\App\Http\Controllers\Web\AdminCustomerController::class, 'block'])->name('customers.block');
        Route::post('/customers/{user}/unblock', [\App\Http\Controllers\Web\AdminCustomerController::class, 'unblock'])->name('customers.unblock');
        Route::post('/customers/{user}/reset', [\App\Http\Controllers\Web\AdminCustomerController::class, 'reset'])->middleware('throttle:10,1,reset')->name('customers.reset');
        Route::get('/mutations', [\App\Http\Controllers\Web\AdminWalletController::class, 'mutations'])->name('mutations.index');
        Route::get('/agents/{user}', [\App\Http\Controllers\Web\AdminWalletController::class, 'agent'])->name('agents.show');
        Route::post('/agents/{user}/correct', [\App\Http\Controllers\Web\AdminWalletController::class, 'correct'])->middleware('throttle:10,1,koreksi')->name('agents.correct');
        Route::get('/topup', [\App\Http\Controllers\Web\AdminTopupController::class, 'edit'])->name('topup.edit');
        Route::put('/topup', [\App\Http\Controllers\Web\AdminTopupController::class, 'update'])->name('topup.update');
        Route::post('/agents/{user}/clear-pin', [\App\Http\Controllers\Web\AdminTopupController::class, 'clearPin'])->name('agents.clear-pin');
        Route::get('/reports', [\App\Http\Controllers\Web\AdminReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [\App\Http\Controllers\Web\AdminReportController::class, 'export'])->middleware('throttle:10,1,ekspor')->name('reports.export');
        Route::get('/logs', [\App\Http\Controllers\Web\AdminReportController::class, 'logs'])->name('logs.index');

        Route::post('/agents/{user}/approve', [AdminAgentController::class, 'approve'])->name('agents.approve');
        Route::post('/agents/{user}/reject', [AdminAgentController::class, 'reject'])->name('agents.reject');
        Route::post('/agents/{user}/suspend', [AdminAgentController::class, 'suspend'])->name('agents.suspend');
        Route::post('/agents/{user}/activate', [AdminAgentController::class, 'activate'])->name('agents.activate');

        Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
        Route::get('/products/margin', [\App\Http\Controllers\Web\AdminMarginController::class, 'index'])->name('products.margin');
        Route::post('/products/margin', [\App\Http\Controllers\Web\AdminMarginController::class, 'store'])->middleware('throttle:10,1,margin')->name('products.margin.store');
        Route::post('/products/margin/urungkan', [\App\Http\Controllers\Web\AdminMarginController::class, 'revert'])->middleware('throttle:10,1,margin')->name('products.margin.revert');
        Route::get('/products/riwayat', [\App\Http\Controllers\Web\AdminMarginController::class, 'history'])->name('products.history');
        Route::patch('/products/{product}', [AdminProductController::class, 'update'])->name('products.update');
        Route::post('/products/sync', [ProductController::class, 'sync'])->name('products.sync');
        Route::post('/products/import', [AdminProductController::class, 'import'])->name('products.import');

        Route::get('/commissions', [AdminCommissionController::class, 'index'])->name('commissions.index');
        Route::post('/commissions', [AdminCommissionController::class, 'store'])->name('commissions.store');
        Route::post('/commissions/backfill', [AdminCommissionController::class, 'backfill'])->name('commissions.backfill');
        Route::post('/commissions/payout-all', [AdminCommissionController::class, 'payoutAll'])->name('commissions.payout-all');
        Route::post('/commissions/{commission}/payout', [AdminCommissionController::class, 'payout'])->name('commissions.payout');
        Route::patch('/commissions/{rule}', [AdminCommissionController::class, 'update'])->name('commissions.update');
        Route::delete('/commissions/{rule}', [AdminCommissionController::class, 'destroy'])->name('commissions.destroy');

        Route::get('/complaints', [\App\Http\Controllers\Web\AdminComplaintController::class, 'index'])->name('complaints.index');
        Route::get('/complaints/{complaint}', [\App\Http\Controllers\Web\AdminComplaintController::class, 'show'])->name('complaints.show');
        Route::post('/complaints/{complaint}/reply', [\App\Http\Controllers\Web\AdminComplaintController::class, 'reply'])->name('complaints.reply');
        Route::post('/complaints/{complaint}/close', [\App\Http\Controllers\Web\AdminComplaintController::class, 'close'])->name('complaints.close');

        // Antrean refund pembeli QRIS
        Route::get('/refunds', [AdminRefundController::class, 'index'])->name('refunds.index');
        Route::post('/refunds/{transaction}/retry', [AdminRefundController::class, 'retry'])
            ->middleware('throttle:20,1')->name('refunds.retry');
        Route::post('/refunds/{transaction}/complete', [AdminRefundController::class, 'complete'])
            ->middleware('throttle:20,1')->name('refunds.complete');

        // Tema warna (mobile + web)
        Route::get('/tema', [WebAppThemeController::class, 'edit'])->name('theme.edit');
        Route::post('/tema', [WebAppThemeController::class, 'update'])->name('theme.update');

        // Konten halaman Akun di aplikasi mobile
        Route::prefix('konten')->name('content.')->group(function () {
            Route::get('/', [AdminContentController::class, 'index'])->name('index');
            Route::get('/faq', [AdminContentController::class, 'faqs'])->name('faqs');
            Route::post('/faq', [AdminContentController::class, 'storeFaq'])->name('faqs.store');
            Route::put('/faq/{faq}', [AdminContentController::class, 'updateFaq'])->name('faqs.update');
            Route::delete('/faq/{faq}', [   AdminContentController::class, 'destroyFaq'])->name('faqs.destroy');
            Route::get('/halaman/{slug}', [AdminContentController::class, 'page'])->name('page');
            Route::put('/halaman/{slug}', [AdminContentController::class, 'updatePage'])->name('page.update');
            Route::delete('/halaman/{slug}', [AdminContentController::class, 'resetGuide'])->name('guide.reset');
            Route::get('/tentang', [AdminContentController::class, 'appInfo'])->name('app-info');
            Route::put('/tentang', [AdminContentController::class, 'updateAppInfo'])->name('app-info.update');

            // Logo aplikasi mobile
            Route::get('/logo', [AdminBrandingController::class, 'edit'])->name('logo');
            Route::post('/logo', [AdminBrandingController::class, 'update'])->name('logo.update');
            Route::delete('/logo', [AdminBrandingController::class, 'reset'])->name('logo.reset');
            Route::get('/logo/ikon-android', [AdminBrandingController::class, 'downloadIcons'])->name('logo.icons'); // <- tambahkan ini
        });
    });
});

/*
|--------------------------------------------------------------------------
| HALAMAN TOKO MODE PATH  (domain-utama/{toko}/...)  -- WAJIB PALING BAWAH
|--------------------------------------------------------------------------
|
| Nama route sama dengan versi subdomain (tenant.login, dst.), jadi view &
| controller tidak perlu tahu mode yang dipakai. Alur:
|   daftar toko (pending) -> superadmin approve -> /{toko} aktif.
| Toko yang belum ada / pending / nonaktif ditangani middleware "tenant"
| (halaman "toko belum bisa dibuka").
|
*/
if (Tenancy::isPathMode()) {
    Route::domain($mainDomain)
        ->prefix('{tenant}')
        ->where(['tenant' => Tenancy::routePattern()])
        ->middleware('tenant')
        ->group(function () {

            Route::get('/', fn() => auth()->check()
                ? redirect()->route('dashboard')
                : redirect()->route('tenant.login'))->name('tenant.home');

            Route::middleware('guest')->group(function () {
                Route::get('/login', [TenantAuthController::class, 'showLogin'])->name('tenant.login');
                Route::post('/login', [TenantAuthController::class, 'login'])
                    ->middleware('throttle:login')->name('tenant.login.store');

                Route::get('/register', [TenantAuthController::class, 'showRegister'])->name('tenant.register');
                Route::post('/register', [TenantAuthController::class, 'register'])
                    ->middleware('throttle:register')->name('tenant.register.store');
            });
        });
}
