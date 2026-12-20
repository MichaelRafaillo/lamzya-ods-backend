<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SalesChannelConnection;
use App\Models\User;

class SalesChannelConnectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('sales_channels.view');
    }

    public function view(User $user, ?SalesChannelConnection $connection = null): bool
    {
        return $user->can('sales_channels.view');
    }

    public function manageCredentials(User $user, ?SalesChannelConnection $connection = null): bool
    {
        return $user->can('sales_channels.manage_credentials');
    }

    public function connect(User $user, ?SalesChannelConnection $connection = null): bool
    {
        return $user->can('sales_channels.connect');
    }

    public function disconnect(User $user, ?SalesChannelConnection $connection = null): bool
    {
        return $user->can('sales_channels.disconnect');
    }

    public function manageCatalogs(User $user, ?SalesChannelConnection $connection = null): bool
    {
        return $user->can('sales_channels.manage_catalogs');
    }

    public function syncProducts(User $user, ?SalesChannelConnection $connection = null): bool
    {
        return $user->can('sales_channels.sync_products');
    }

    public function manageTracking(User $user, ?SalesChannelConnection $connection = null): bool
    {
        return $user->can('sales_channels.manage_tracking');
    }

    public function viewDiagnostics(User $user, ?SalesChannelConnection $connection = null): bool
    {
        return $user->can('sales_channels.view_diagnostics');
    }
}
