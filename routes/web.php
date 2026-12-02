<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::home')->name('home');

Route::livewire('/registracia', 'pages::register')->name('register');
Route::livewire('/prihlasenie', 'pages::login')->name('login');

Route::livewire('/kategoria/{category:slug}', 'pages::category')->name('category.show');
Route::livewire('/kategoria/{category:slug}/{subcategory:slug}', 'pages::category')->name('subcategory.show');

Route::livewire('/produkt/vytvorit', 'pages::product.create')->name('create.product')->middleware('auth');

Route::livewire('/admin/dashboard', 'pages::admin.dashboard')->name('admin.dashboard')->middleware(['auth', 'admin']);

Route::livewire('/{user:id}/nastavenia', 'pages::user.settings')->name('user.settings')->middleware('auth');

Route::livewire('/produkt/{product:slug}', 'pages::product.show')->name('product.show');