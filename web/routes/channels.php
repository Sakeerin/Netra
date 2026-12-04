<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('netra.user.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});
