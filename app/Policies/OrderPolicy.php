<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    public function view(User $user, Order $order): Response
    {
        if ($user->isAdmin() || $order->isBuyer($user)) {
            return Response::allow();
        }

        if ($order->isSeller($user) && ! in_array($order->status, [OrderStatus::Pending, OrderStatus::Expired], true)) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }
}
