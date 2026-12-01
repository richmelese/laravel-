<?php

use Illuminate\Support\Facades\Route;

Route::group(['prefix' => config('car.car_route_prefix', 'car')], function () {
    Route::get('/', 'CarController@index')->name('api.car.search');
    Route::get('/filters', 'CarController@filters')->name('api.car.filters');
    // Car rental companies (vendors) — must be registered before /{slug}
    Route::get('/vendors', 'VendorController@index')->name('api.car.vendors');
    Route::get('/vendor/{id}', 'VendorController@show')->name('api.car.vendor')->where('id', '[0-9]+');
    Route::get('/{slug}', 'CarController@detail')->name('api.car.detail');
});

