<?php

use App\Http\Controllers\ChatImageController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::home')->name('home');

Route::livewire('/registracia', 'pages::register')->name('register');
Route::livewire('/prihlasenie', 'pages::login')->name('login');

Route::livewire('/produkty', 'pages::products')->name('products.index');

Route::livewire('/kategoria/{category:slug}', 'pages::category')->name('category.show');
Route::livewire('/kategoria/{category:slug}/{subcategory:slug}', 'pages::category')->name('subcategory.show');

Route::livewire('/produkt/vytvorit', 'pages::product.create')->name('create.product')->middleware('auth');

Route::livewire('/admin/dashboard', 'pages::admin.dashboard')->name('admin.dashboard')->middleware(['auth', 'admin']);
Route::livewire('/admin/spory', 'pages::admin.disputes')->name('admin.disputes')->middleware(['auth', 'admin']);

Route::livewire('/objednavky', 'pages::orders.index')->name('orders.index')->middleware('auth');
Route::livewire('/objednavky/{order}', 'pages::orders.show')->name('orders.show')->middleware(['auth', 'can:view,order']);
Route::livewire('/penazenka', 'pages::wallet')->name('wallet')->middleware('auth');
Route::redirect('/zostatok', '/penazenka');
Route::redirect('/vyplaty', '/penazenka');

Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

Route::get('/chat/obrazok/{message}/{index}', ChatImageController::class)->whereNumber('index')->name('chat.image')->middleware('auth');

Route::livewire('/pouzivatel/{user:id}', 'pages::user.show')->name('user.show');

Route::livewire('/{user:id}/nastavenia', 'pages::user.settings')->name('user.settings')->middleware('auth');

Route::livewire('/produkt/{product:slug}', 'pages::product.show')->name('product.show');
