<?php

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware('guest')->group(function (): void {
    Route::livewire('/login', 'pages::auth.login')->name('login');
});

Route::post('/logout', function (Request $request): RedirectResponse {
    Auth::guard('web')->logout();

    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function (): void {
    Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
    Route::livewire('/orders', 'pages::admin.orders')->name('orders');
    Route::livewire('/orders/create', 'pages::admin.order-create')->name('orders.create');
    Route::livewire('/orders/{order}', 'pages::admin.order')->name('orders.show');
    Route::livewire('/products', 'pages::admin.products')->name('products');
    Route::livewire('/products/{product}', 'pages::admin.product')->name('products.show');
    Route::livewire('/product-categories', 'pages::admin.product-categories')->name('product-categories');
    Route::livewire('/measurement-templates', 'pages::admin.measurement-templates')->name('measurement-templates');
    Route::livewire('/measurement-templates/{template}', 'pages::admin.measurement-template')->name('measurement-templates.show');
    Route::livewire('/measurement-fields', 'pages::admin.measurement-fields')->name('measurement-fields');
    Route::livewire('/gallery', 'pages::admin.gallery')->name('gallery');
    Route::livewire('/customers', 'pages::admin.customers')->name('customers');
    Route::livewire('/tasks', 'pages::admin.tasks')->name('tasks');
    Route::livewire('/transactions', 'pages::admin.transactions')->name('transactions');
    Route::livewire('/vendors', 'pages::admin.vendors')->name('vendors');
    Route::livewire('/ui-kit', 'pages::admin.ui-kit')->name('ui-kit');
});
