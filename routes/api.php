<?php

use App\Http\Controllers\Api\AdminAgentController;
use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CallbackController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\DepositController;
use App\Http\Controllers\Api\IakCallbackController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\AdminProductController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AppThemeController;
use App\Http\Controllers\Api\BrandingController;
use App\Http\Controllers\Api\IconPullController;


/*
|--------------------------------------------------------------------------
| PUBLIC
|--------------------------------------------------------------------------
|
| Endpoint yang tidak membutuhkan authentication Sanctum.
|
*/

/*
|--------------------------------------------------------------------------
| AUTH
|--------------------------------------------------------------------------
*/

/*
| Semua endpoint di grup ini membaca toko (tenant) dari subdomain
| atau header X-Tenant lewat middleware "tenant".
|
|   - toko-abc.ospay.test  -> tenant "toko-abc"
|   - ospay.test           -> situs utama (tanpa tenant)
*/

Route::middleware('tenant')->group(function () {

    // Cek kode toko + ambil nama toko (dipakai aplikasi Flutter)
    Route::get('/tenant', [
        AuthController::class,
        'tenant',
    ]);

    Route::post('/register', [
        AuthController::class,
        'register',
    ])->middleware('throttle:register');

    Route::post('/register-agen', [
        AuthController::class,
        'registerAgen',
    ])->middleware('throttle:register');

    Route::post('/login', [
        AuthController::class,
        'login',
    ])->middleware('throttle:login');

    // Lupa password: kirim tautan atur ulang lewat email (jawaban selalu sama)
    Route::post('/forgot-password', [
        \App\Http\Controllers\Web\Auth\PasswordResetController::class,
        'sendLinkApi',
    ])->middleware('throttle:5,1');
});

/*
|--------------------------------------------------------------------------
| PAYMENT CALLBACK
|--------------------------------------------------------------------------
|
| Endpoint ini PUBLIC karena dipanggil oleh server eksternal:
|
| - Midtrans
| - IAK
|
| Jangan pasang auth:sanctum di sini.
|
*/

/*
|--------------------------------------------------------------------------
| MIDTRANS CALLBACK
|--------------------------------------------------------------------------
*/

Route::post('/callback/midtrans', [
    CallbackController::class,
    'midtrans',
])->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class . ':api')->middleware('throttle:callback');

/*
|--------------------------------------------------------------------------
| IAK CALLBACK
|--------------------------------------------------------------------------
*/

Route::post(
    '/callback/iak',
    IakCallbackController::class
)->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class . ':api')->middleware('throttle:callback');

Route::get('/app/theme', [AppThemeController::class, 'show']);
Route::get('/app/branding', [BrandingController::class, 'show']);
Route::get('/app/logo', [BrandingController::class, 'logo']);
Route::get('/app/icons', IconPullController::class)->middleware('throttle:10,1');

/*
|--------------------------------------------------------------------------
| AUTHENTICATED
|--------------------------------------------------------------------------
*/

Route::middleware(['tenant', 'auth:sanctum', 'tenant.access'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | AUTH USER
    |--------------------------------------------------------------------------
    */

    Route::post('/logout', [
        AuthController::class,
        'logout',
    ]);

    Route::get('/me', [
        AuthController::class,
        'me',
    ]);

    // Token FCM perangkat (notifikasi transaksi sukses)
    Route::post('/device-token', [DeviceTokenController::class, 'store']);
    Route::delete('/device-token', [DeviceTokenController::class, 'destroy']);

    Route::put('/profile', [
        AuthController::class,
        'updateProfile',
    ]);

    Route::put('/profile/password', [
        AuthController::class,
        'changePassword',
    ]);


    /*
    |--------------------------------------------------------------------------
    | USER + AGEN
    |--------------------------------------------------------------------------
    |
    | User dan agen sama-sama dapat:
    |
    | - melihat produk
    | - melakukan transaksi
    | - melihat transaksi sendiri
    |
    */

    Route::middleware('role:agen,user')->group(function () {

        /*
        |--------------------------------------------------------------------------
        | PRODUCTS
        |--------------------------------------------------------------------------
        */

        Route::get('/products', [
            ProductController::class,
            'index',
        ]);


        /*
        |--------------------------------------------------------------------------
        | TRANSACTIONS
        |--------------------------------------------------------------------------
        */

        Route::get('/transactions', [
            TransactionController::class,
            'index',
        ]);

        Route::post('/transactions', [
            TransactionController::class,
            'store',
        ])->middleware(['throttle:20,1', \App\Http\Middleware\RequireAgentPin::class . ':app']);

        Route::get('/transactions/{transaction}', [
            TransactionController::class,
            'show',
        ]);

        // Struk
        Route::get('/transactions/{transaction}/receipt', [\App\Http\Controllers\Web\ReceiptController::class, 'show']);
        Route::put('/transactions/{transaction}/receipt', [\App\Http\Controllers\Web\ReceiptController::class, 'price']);

        // Komplain
        Route::get('/complaints', [\App\Http\Controllers\Web\ComplaintController::class, 'index']);
        Route::get('/complaints/{complaint}', [\App\Http\Controllers\Web\ComplaintController::class, 'show']);
        Route::post('/transactions/{transaction}/complaint', [\App\Http\Controllers\Web\ComplaintController::class, 'store'])->middleware('throttle:5,1,komplain');
        Route::post('/complaints/{complaint}/reply', [\App\Http\Controllers\Web\ComplaintController::class, 'reply'])->middleware('throttle:10,1,balas');

        // Nomor favorit
        Route::get('/favorites', [\App\Http\Controllers\Web\FavoriteController::class, 'index']);
        Route::post('/favorites', [\App\Http\Controllers\Web\FavoriteController::class, 'store'])->middleware('throttle:30,1,favorit');
        Route::delete('/favorites/{favorite}', [\App\Http\Controllers\Web\FavoriteController::class, 'destroy']);

        Route::get('/announcements', [\App\Http\Controllers\Web\AnnouncementController::class, 'api']);

        // Hapus akun
        Route::get('/account/close', [\App\Http\Controllers\Web\AccountClosureController::class, 'status']);
        Route::post('/account/close', [\App\Http\Controllers\Web\AccountClosureController::class, 'destroy'])->middleware('throttle:5,1,tutup');
    });


    /*
    |--------------------------------------------------------------------------
    | AGEN ONLY
    |--------------------------------------------------------------------------
    |
    | Semua fitur khusus agen berada di bawah:
    |
    | /api/agen/...
    |
    */

    Route::middleware('role:agen')
        ->prefix('agen')
        ->group(function () {

            /*
            |--------------------------------------------------------------------------
            | WALLET
            |--------------------------------------------------------------------------
            */

            Route::get('/wallet', [
                WalletController::class,
                'show',
            ]);


            /*
            |--------------------------------------------------------------------------
            | DEPOSIT
            |--------------------------------------------------------------------------
            |
            | Flow:
            |
            | POST /agen/deposits
            |        ↓
            | Midtrans
            |        ↓
            | QRIS
            |        ↓
            | Midtrans callback
            |        ↓
            | Deposit paid
            |        ↓
            | Wallet credit
            |
            */

            Route::get('/deposits', [
                DepositController::class,
                'index',
            ]);

            Route::post('/deposits', [
                DepositController::class,
                'store',
            ])->middleware('throttle:10,1');

            Route::get('/deposits/methods', [DepositController::class, 'methods']);

            // PIN transaksi
            Route::get('/pin', [\App\Http\Controllers\Web\PinController::class, 'status']);
            Route::put('/pin', [\App\Http\Controllers\Web\PinController::class, 'update'])->middleware('throttle:10,1,pin');
            Route::post('/pin/code', [\App\Http\Controllers\Web\PinController::class, 'sendCode'])->middleware('throttle:5,1,pinkode');

            Route::get('/deposits/{deposit}', [
                DepositController::class,
                'show',
            ]);


            /*
            |--------------------------------------------------------------------------
            | SUB USERS
            |--------------------------------------------------------------------------
            */

            Route::get('/sub-users', [
                AgentController::class,
                'subUsers',
            ]);

            Route::post('/sub-users', [
                AgentController::class,
                'storeSubUser',
            ]);


            /*
            |--------------------------------------------------------------------------
            | COMMISSIONS
            |--------------------------------------------------------------------------
            */

            Route::get('/commissions', [
                AgentController::class,
                'commissions',
            ]);
        });


    /*
    |--------------------------------------------------------------------------
    | SUPERADMIN ONLY
    |--------------------------------------------------------------------------
    |
    | Semua fitur admin berada di bawah:
    |
    | /api/admin/...
    |
    */

    Route::middleware(['role:superadmin', \App\Http\Middleware\LogAdminAction::class])
        ->prefix('admin')
        ->group(function () {

            /*
            |--------------------------------------------------------------------------
            | AGENT MANAGEMENT
            |--------------------------------------------------------------------------
            */

            Route::get('/agents', [
                AdminAgentController::class,
                'index',
            ]);

            Route::get('/agents/pending', [
                AdminAgentController::class,
                'pending',
            ]);

            Route::post('/agents/{user}/approve', [
                AdminAgentController::class,
                'approve',
            ]);

            Route::post('/agents/{user}/reject', [
                AdminAgentController::class,
                'reject',
            ]);

            Route::post('/agents/{user}/suspend', [
                AdminAgentController::class,
                'suspend',
            ]);

            Route::post('/agents/{user}/activate', [
                AdminAgentController::class,
                'activate',
            ]);


            /*
            |--------------------------------------------------------------------------
            | PRODUCT SYNC
            |--------------------------------------------------------------------------
            |
            | Untuk sementara hanya sync produk dari IAK.
            |
            | Management harga lengkap dapat dibuat
            | pada tahap berikutnya.
            |
            */
            Route::post('/products/sync', [
            ProductController::class,
            'sync',
        ]);

        Route::get('/products', [
            AdminProductController::class,
            'index',
        ]);

            Route::patch('/products/{product}', [
                AdminProductController::class,
                'update',
            ]);
        });
});

/*
| Rute halaman Akun (app-info, faqs, pages, komisi, kelola konten).
*/
require __DIR__ . '/api_content.php';
require __DIR__ . '/api_inquiry.php';
require __DIR__ . '/api_pasca.php';
