<?php

use App\Http\Controllers\KafkaController;
use Illuminate\Support\Facades\Route;

Route::post('/kafka/send', [KafkaController::class, 'send']);
