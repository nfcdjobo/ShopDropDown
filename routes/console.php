<?php

use Illuminate\Foundation\Inspiring;
use App\Models\LoginOtp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Double authentification : supprime chaque nuit les codes de plus de 24 h
Schedule::command('model:prune', ['--model' => [LoginOtp::class]])->daily();
