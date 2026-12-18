<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\Channels\ChannelManagerController;
use App\Http\Controllers\Channels\ChannelReviewsController;
use Illuminate\Support\Facades\Route;

Route::prefix('channel-manager')->name('channel-manager.')->middleware(['channels', 'can:'.PermissionEnum::ChannelView->value])->group(function () {
    Route::get('/', [ChannelManagerController::class, 'overview'])->name('overview');
    Route::get('inventory', [ChannelManagerController::class, 'inventory'])->name('inventory');
    Route::get('bookings', [ChannelManagerController::class, 'bookings'])->name('bookings');
    Route::get('channels', [ChannelManagerController::class, 'channels'])->name('channels');
    Route::get('activity', [ChannelManagerController::class, 'activity'])->name('activity');
    Route::get('reviews', [ChannelReviewsController::class, 'index'])->name('reviews');
    Route::post('reviews/{review}/reply', [ChannelReviewsController::class, 'reply'])->whereNumber('review')->middleware('can:'.PermissionEnum::ChannelReply->value)->name('reviews.reply');
});
