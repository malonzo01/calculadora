<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Volt::route('/', 'calculadora')->name('calculadora.home');
Route::redirect('/calculadora', '/', 301)->name('calculadora');

Route::view('/politicas-de-privacidad', 'politicas-privacidad')->name('politicas.privacidad');
Route::redirect('/privacidad', '/politicas-de-privacidad', 301)->name('privacidad');
