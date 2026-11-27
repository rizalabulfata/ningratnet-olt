<?php

use App\Models\User;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Queue;

test('guests cannot access horizon dashboard', function () {
    $this->get('/horizon')->assertForbidden();
});

test('viewer cannot access horizon dashboard', function () {
    $user = User::factory()->viewer()->create();

    $this->actingAs($user)->get('/horizon')->assertForbidden();
});

test('operator cannot access horizon dashboard', function () {
    $user = User::factory()->operator()->create();

    $this->actingAs($user)->get('/horizon')->assertForbidden();
});

test('super admin can access horizon dashboard', function () {
    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)->get('/horizon')->assertOk();
});

test('jobs can be dispatched to telegram, telnet, and default queues', function () {
    Queue::fake();

    dispatch(fn () => null)->onQueue('telegram');
    dispatch(fn () => null)->onQueue('telnet');
    dispatch(fn () => null)->onQueue('default');

    Queue::assertPushedOn('telegram', CallQueuedClosure::class);
    Queue::assertPushedOn('telnet', CallQueuedClosure::class);
    Queue::assertPushedOn('default', CallQueuedClosure::class);
});
