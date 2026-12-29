<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Admin\Pos;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CottageController;
use App\Http\Controllers\DiningController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NearbyPlaceController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PhotoCopyController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
*/
Route::get('/', HomeController::class)->name('home');

Route::get('/cottages', [CottageController::class, 'index'])->name('cottages.index');
Route::get('/cottages/{slug}', [CottageController::class, 'show'])->name('cottages.show');
// Old addresses from when the cottages were called cabanas (e.g. /cabanas/couple-cabana).
Route::permanentRedirect('/cabanas', '/cottages');
Route::get('/cabanas/{slug}', fn (string $slug) => redirect()->route('cottages.show', str_replace('cabana', 'cottage', $slug), 301));

Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
Route::get('/packages/{slug}', [PackageController::class, 'show'])->name('packages.show');

Route::get('/dining', DiningController::class)->name('dining');

Route::get('/nearby-places', [NearbyPlaceController::class, 'index'])->name('places.index');
Route::get('/nearby-places/{slug}', [NearbyPlaceController::class, 'show'])->name('places.show');

Route::get('/gallery', GalleryController::class)->name('gallery');

Route::get('/contact', [ContactController::class, 'create'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');

Route::get('/book', [BookingController::class, 'create'])->name('book');
Route::post('/book', [BookingController::class, 'store'])->middleware('throttle:10,1')->name('book.store');
Route::get('/booking/{reference}', [BookingController::class, 'show'])->middleware('throttle:30,1')->name('booking.show');
Route::get('/api/availability', [BookingController::class, 'availability'])->middleware('throttle:60,1')->name('availability');

// A smaller copy of an uploaded photo that hasn't been made yet; existing copies are served by the web server.
Route::get('/uploads/{path}', PhotoCopyController::class)->where('path', '.+-[0-9]+\.(webp|jpg)')->name('uploads.copy');

/*
|--------------------------------------------------------------------------
| Admin panel
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');

    Route::resource('cottages', Admin\CottageController::class)->except('show');
    Route::resource('packages', Admin\PackageController::class)->except('show');
    Route::resource('places', Admin\NearbyPlaceController::class)->except('show');
    Route::resource('menu', Admin\MenuSectionController::class)->parameters(['menu' => 'section'])->except('show');

    Route::get('gallery', [Admin\GalleryImageController::class, 'index'])->name('gallery.index');
    Route::post('gallery', [Admin\GalleryImageController::class, 'store'])->name('gallery.store');
    Route::patch('gallery/{image}', [Admin\GalleryImageController::class, 'update'])->name('gallery.update');
    Route::delete('gallery/{image}', [Admin\GalleryImageController::class, 'destroy'])->name('gallery.destroy');

    Route::get('bookings', [Admin\BookingController::class, 'index'])->name('bookings.index');
    Route::get('bookings/{booking}', [Admin\BookingController::class, 'show'])->name('bookings.show');
    Route::patch('bookings/{booking}/status', [Admin\BookingController::class, 'updateStatus'])->name('bookings.status');
    Route::delete('bookings/{booking}', [Admin\BookingController::class, 'destroy'])->name('bookings.destroy');

    Route::get('messages', [Admin\ContactMessageController::class, 'index'])->name('messages.index');
    Route::patch('messages/{message}/read', [Admin\ContactMessageController::class, 'markRead'])->name('messages.read');
    Route::delete('messages/{message}', [Admin\ContactMessageController::class, 'destroy'])->name('messages.destroy');

    Route::get('settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
    Route::post('settings', [Admin\SettingsController::class, 'update'])->name('settings.update');

    Route::resource('staff', Admin\StaffController::class)->parameters(['staff' => 'user'])->except('show');

    // Raw stock store: purchases are only added, never edited or deducted.
    Route::get('store', [Admin\StoreController::class, 'index'])->name('store.index');
    Route::post('store/entries', [Admin\StoreController::class, 'store'])->name('store.entries.store');
    Route::get('store/items', [Admin\StoreItemController::class, 'index'])->name('store.items.index');
    Route::post('store/items', [Admin\StoreItemController::class, 'store'])->name('store.items.store');
    Route::put('store/items/{item}', [Admin\StoreItemController::class, 'update'])->name('store.items.update');
});

/*
|--------------------------------------------------------------------------
| POS & billing (admins and cashiers)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'pos'])->prefix('admin/pos')->name('admin.pos.')->group(function () {
    Route::get('/', [Pos\SaleController::class, 'create'])->name('sale');
    Route::post('sale', [Pos\SaleController::class, 'store'])->name('sale.store');

    Route::get('bills', [Pos\BillController::class, 'index'])->name('bills.index');
    Route::get('bills/{bill}', [Pos\BillController::class, 'show'])->name('bills.show');
    Route::get('bills/{bill}/receipt', [Pos\BillController::class, 'receipt'])->name('bills.receipt');
    Route::get('bills/{bill}/print', [Pos\BillController::class, 'print'])->name('bills.print');
    Route::get('bills/{bill}/pdf', [Pos\BillController::class, 'pdf'])->name('bills.pdf');
    Route::patch('bills/{bill}/usd-rate', [Pos\BillController::class, 'usdRate'])->name('bills.usd-rate');

    Route::get('rooms', [Pos\RoomController::class, 'index'])->name('rooms.index');
    Route::get('rooms/availability', [Pos\RoomController::class, 'availability'])->name('rooms.availability');
    Route::post('rooms/walk-in', [Pos\RoomController::class, 'walkIn'])->name('rooms.walk-in');
    Route::post('stays/{booking}/check-in', [Pos\RoomController::class, 'checkIn'])->name('stays.check-in');
    Route::post('stays/{booking}/advance', [Pos\RoomController::class, 'advance'])->name('stays.advance');
    Route::post('stays/{booking}/check-out', [Pos\RoomController::class, 'checkOut'])->name('stays.check-out');

    Route::get('stays/{booking}/folio', [Pos\FolioController::class, 'show'])->name('folio.show');
    Route::get('stays/{booking}/invoice', [Pos\FolioController::class, 'invoice'])->name('folio.invoice');
    Route::get('stays/{booking}/folio/print', [Pos\FolioController::class, 'print'])->name('folio.print');
    Route::get('stays/{booking}/folio/pdf', [Pos\FolioController::class, 'pdf'])->name('folio.pdf');
    Route::post('stays/{booking}/folio/items', [Pos\FolioController::class, 'addItems'])->name('folio.items.store');
    Route::patch('stays/{booking}/folio/items/{line}', [Pos\FolioController::class, 'updateItem'])->name('folio.items.update');
    Route::delete('stays/{booking}/folio/items/{line}', [Pos\FolioController::class, 'removeItem'])->name('folio.items.destroy');
    Route::patch('stays/{booking}/folio/meal-lines/{line}', [Pos\FolioController::class, 'updateMeal'])->name('folio.meals.update');
    Route::delete('stays/{booking}/folio/meal-lines/{line}', [Pos\FolioController::class, 'removeMeal'])->name('folio.meals.destroy');
    Route::post('stays/{booking}/folio/payments', [Pos\FolioController::class, 'addPayments'])->name('folio.payments.store');
    Route::patch('stays/{booking}/folio/payments/{payment}', [Pos\FolioController::class, 'updatePayment'])->name('folio.payments.update');
    Route::delete('stays/{booking}/folio/payments/{payment}', [Pos\FolioController::class, 'removePayment'])->name('folio.payments.destroy');
    Route::patch('stays/{booking}/folio/discount', [Pos\FolioController::class, 'discount'])->name('folio.discount');

    // Customers are added and edited in a pop-up form on the list and detail pages.
    Route::resource('customers', Pos\CustomerController::class)->except(['create', 'edit']);

    Route::middleware('admin')->group(function () {
        Route::get('items', [Pos\ItemController::class, 'index'])->name('items.index');
        Route::get('items/create', [Pos\ItemController::class, 'create'])->name('items.create');
        Route::post('items', [Pos\ItemController::class, 'store'])->name('items.store');
        Route::get('items/{item}/edit', [Pos\ItemController::class, 'edit'])->name('items.edit');
        Route::put('items/{item}', [Pos\ItemController::class, 'update'])->name('items.update');
        Route::delete('items/{item}', [Pos\ItemController::class, 'destroy'])->name('items.destroy');

        Route::post('categories', [Pos\CategoryController::class, 'store'])->name('categories.store');
        Route::put('categories-order', [Pos\CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::put('categories/{category}', [Pos\CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [Pos\CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::patch('bills/{bill}/void', [Pos\BillController::class, 'void'])->name('bills.void');
        Route::get('reports', Pos\ReportController::class)->name('reports');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
