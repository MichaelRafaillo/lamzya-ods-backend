<?php

declare(strict_types=1);

/**
 * Source of truth for permission definitions and system role matrices.
 * Seeded into Spatie tables; do not invent permissions outside this catalog.
 *
 * @return array{
 *     permissions: list<array{name: string, module: string, label: string, description?: string, is_sensitive?: bool}>,
 *     roles: array<string, array{label: string, description: string, permissions: list<string>|'*'}>
 * }
 */
return [
    'permissions' => [
        // Dashboard
        ['name' => 'dashboard.view', 'module' => 'dashboard', 'label' => 'View dashboard'],

        // Zyra chat
        ['name' => 'ai.chat.use', 'module' => 'ai_chat', 'label' => 'Use Zyra assistant'],

        // Analytics
        ['name' => 'analytics.view', 'module' => 'analytics', 'label' => 'View analytics'],

        // Users
        ['name' => 'users.view', 'module' => 'users', 'label' => 'View staff users'],
        ['name' => 'users.create', 'module' => 'users', 'label' => 'Create staff users', 'is_sensitive' => true],
        ['name' => 'users.update', 'module' => 'users', 'label' => 'Update staff users'],
        ['name' => 'users.delete', 'module' => 'users', 'label' => 'Delete staff users', 'is_sensitive' => true],

        // Customers
        ['name' => 'customers.view', 'module' => 'customers', 'label' => 'View customers'],
        ['name' => 'customers.create', 'module' => 'customers', 'label' => 'Create customers'],
        ['name' => 'customers.update', 'module' => 'customers', 'label' => 'Update customers'],
        ['name' => 'customers.delete', 'module' => 'customers', 'label' => 'Delete customers'],

        // Segments
        ['name' => 'segments.view', 'module' => 'segments', 'label' => 'View segments'],
        ['name' => 'segments.create', 'module' => 'segments', 'label' => 'Create segments'],
        ['name' => 'segments.update', 'module' => 'segments', 'label' => 'Update segments'],
        ['name' => 'segments.delete', 'module' => 'segments', 'label' => 'Delete segments'],

        // Orders
        ['name' => 'orders.view', 'module' => 'orders', 'label' => 'View orders'],
        ['name' => 'orders.create', 'module' => 'orders', 'label' => 'Create orders'],
        ['name' => 'orders.update', 'module' => 'orders', 'label' => 'Update orders'],
        ['name' => 'orders.assign_driver', 'module' => 'orders', 'label' => 'Assign drivers'],
        ['name' => 'orders.update_status', 'module' => 'orders', 'label' => 'Update order status'],
        ['name' => 'orders.update_payment', 'module' => 'orders', 'label' => 'Update payment status'],

        // Abandoned checkouts
        ['name' => 'abandoned_checkouts.view', 'module' => 'abandoned_checkouts', 'label' => 'View abandoned checkouts'],
        ['name' => 'abandoned_checkouts.manage', 'module' => 'abandoned_checkouts', 'label' => 'Manage abandoned checkouts'],

        // Collections
        ['name' => 'collections.view', 'module' => 'collections', 'label' => 'View collections'],
        ['name' => 'collections.create', 'module' => 'collections', 'label' => 'Create collections'],
        ['name' => 'collections.update', 'module' => 'collections', 'label' => 'Update collections'],
        ['name' => 'collections.delete', 'module' => 'collections', 'label' => 'Delete collections'],

        // Products
        ['name' => 'products.view', 'module' => 'products', 'label' => 'View products'],
        ['name' => 'products.create', 'module' => 'products', 'label' => 'Create products'],
        ['name' => 'products.update', 'module' => 'products', 'label' => 'Update products'],
        ['name' => 'products.delete', 'module' => 'products', 'label' => 'Delete products'],

        // CMS
        ['name' => 'cms.view', 'module' => 'cms', 'label' => 'View CMS'],
        ['name' => 'cms.create', 'module' => 'cms', 'label' => 'Create CMS content'],
        ['name' => 'cms.update', 'module' => 'cms', 'label' => 'Update CMS content'],
        ['name' => 'cms.delete', 'module' => 'cms', 'label' => 'Delete CMS content'],
        ['name' => 'cms.customize', 'module' => 'cms', 'label' => 'Customize CMS pages'],

        // Shipping
        ['name' => 'shipping_rates.view', 'module' => 'shipping', 'label' => 'View shipping rates'],
        ['name' => 'shipping_rates.create', 'module' => 'shipping', 'label' => 'Create shipping rates'],
        ['name' => 'shipping_rates.update', 'module' => 'shipping', 'label' => 'Update shipping rates'],
        ['name' => 'shipping_rates.delete', 'module' => 'shipping', 'label' => 'Delete shipping rates'],

        // Discounts
        ['name' => 'discounts.view', 'module' => 'discounts', 'label' => 'View discounts'],
        ['name' => 'discounts.create', 'module' => 'discounts', 'label' => 'Create discounts'],
        ['name' => 'discounts.update', 'module' => 'discounts', 'label' => 'Update discounts'],
        ['name' => 'discounts.delete', 'module' => 'discounts', 'label' => 'Delete discounts'],

        // Inventory locations
        ['name' => 'inventories.view', 'module' => 'inventories', 'label' => 'View inventory locations'],
        ['name' => 'inventories.create', 'module' => 'inventories', 'label' => 'Create inventory locations'],
        ['name' => 'inventories.update', 'module' => 'inventories', 'label' => 'Update inventory locations'],
        ['name' => 'inventories.delete', 'module' => 'inventories', 'label' => 'Delete inventory locations'],

        // Transfers
        ['name' => 'inventory_transfers.view', 'module' => 'inventory_transfers', 'label' => 'View transfers'],
        ['name' => 'inventory_transfers.create', 'module' => 'inventory_transfers', 'label' => 'Create transfers'],
        ['name' => 'inventory_transfers.update', 'module' => 'inventory_transfers', 'label' => 'Update transfers'],
        ['name' => 'inventory_transfers.approve', 'module' => 'inventory_transfers', 'label' => 'Approve transfers', 'is_sensitive' => true],
        ['name' => 'inventory_transfers.cancel', 'module' => 'inventory_transfers', 'label' => 'Cancel transfers'],

        // Purchases
        ['name' => 'inventory_purchases.view', 'module' => 'inventory_purchases', 'label' => 'View purchases'],
        ['name' => 'inventory_purchases.create', 'module' => 'inventory_purchases', 'label' => 'Create purchases'],
        ['name' => 'inventory_purchases.update', 'module' => 'inventory_purchases', 'label' => 'Update purchases'],
        ['name' => 'inventory_purchases.receive', 'module' => 'inventory_purchases', 'label' => 'Receive purchases', 'is_sensitive' => true],
        ['name' => 'inventory_purchases.cancel', 'module' => 'inventory_purchases', 'label' => 'Cancel purchases'],

        // AI admin
        ['name' => 'ai.settings.manage', 'module' => 'ai_admin', 'label' => 'Manage AI settings', 'is_sensitive' => true],
        ['name' => 'ai.usage.view', 'module' => 'ai_admin', 'label' => 'View AI usage'],
        ['name' => 'ai.audit.view', 'module' => 'ai_admin', 'label' => 'View AI audit logs'],

        // RBAC admin
        ['name' => 'roles.view', 'module' => 'rbac', 'label' => 'View roles'],
        ['name' => 'roles.create', 'module' => 'rbac', 'label' => 'Create roles', 'is_sensitive' => true],
        ['name' => 'roles.update', 'module' => 'rbac', 'label' => 'Update roles', 'is_sensitive' => true],
        ['name' => 'roles.delete', 'module' => 'rbac', 'label' => 'Delete roles', 'is_sensitive' => true],
        ['name' => 'roles.assign', 'module' => 'rbac', 'label' => 'Assign roles to users', 'is_sensitive' => true],

        // Sales channels
        ['name' => 'sales_channels.view', 'module' => 'sales_channels', 'label' => 'View sales channels'],
        ['name' => 'sales_channels.manage_credentials', 'module' => 'sales_channels', 'label' => 'Manage channel credentials', 'is_sensitive' => true],
        ['name' => 'sales_channels.connect', 'module' => 'sales_channels', 'label' => 'Connect sales channels', 'is_sensitive' => true],
        ['name' => 'sales_channels.disconnect', 'module' => 'sales_channels', 'label' => 'Disconnect sales channels', 'is_sensitive' => true],
        ['name' => 'sales_channels.manage_catalogs', 'module' => 'sales_channels', 'label' => 'Manage channel catalogs'],
        ['name' => 'sales_channels.sync_products', 'module' => 'sales_channels', 'label' => 'Sync channel products'],
        ['name' => 'sales_channels.manage_tracking', 'module' => 'sales_channels', 'label' => 'Manage channel tracking', 'is_sensitive' => true],
        ['name' => 'sales_channels.view_diagnostics', 'module' => 'sales_channels', 'label' => 'View channel diagnostics'],
    ],

    'roles' => [
        'administrator' => [
            'label' => 'Administrator',
            'description' => 'Full system access including RBAC and AI settings.',
            'permissions' => '*',
        ],
        'moderator' => [
            'label' => 'Moderator',
            'description' => 'Operations access with limited user management. No AI admin or RBAC.',
            'permissions' => [
                'dashboard.view',
                'ai.chat.use',
                'analytics.view',
                'users.view',
                'users.update',
                'customers.view',
                'customers.create',
                'customers.update',
                'customers.delete',
                'segments.view',
                'segments.create',
                'segments.update',
                'segments.delete',
                'orders.view',
                'orders.create',
                'orders.update',
                'orders.assign_driver',
                'orders.update_status',
                'orders.update_payment',
                'abandoned_checkouts.view',
                'abandoned_checkouts.manage',
                'collections.view',
                'collections.create',
                'collections.update',
                'collections.delete',
                'products.view',
                'products.create',
                'products.update',
                'products.delete',
                'cms.view',
                'cms.create',
                'cms.update',
                'cms.delete',
                'cms.customize',
                'shipping_rates.view',
                'shipping_rates.create',
                'shipping_rates.update',
                'shipping_rates.delete',
                'discounts.view',
                'discounts.create',
                'discounts.update',
                'discounts.delete',
                'inventories.view',
                'inventories.create',
                'inventories.update',
                'inventories.delete',
                'inventory_transfers.view',
                'inventory_transfers.create',
                'inventory_transfers.update',
                'inventory_transfers.approve',
                'inventory_transfers.cancel',
                'inventory_purchases.view',
                'inventory_purchases.create',
                'inventory_purchases.update',
                'inventory_purchases.receive',
                'inventory_purchases.cancel',
                'sales_channels.view',
                'sales_channels.sync_products',
                'sales_channels.manage_catalogs',
                'sales_channels.view_diagnostics',
            ],
        ],
        'editor' => [
            'label' => 'Editor',
            'description' => 'Catalog, CMS, and sales write access. No inventory write, users, or AI admin.',
            'permissions' => [
                'dashboard.view',
                'ai.chat.use',
                'analytics.view',
                'customers.view',
                'customers.create',
                'customers.update',
                'customers.delete',
                'segments.view',
                'segments.create',
                'segments.update',
                'segments.delete',
                'orders.view',
                'orders.create',
                'orders.update',
                'orders.assign_driver',
                'orders.update_status',
                'orders.update_payment',
                'abandoned_checkouts.view',
                'abandoned_checkouts.manage',
                'collections.view',
                'collections.create',
                'collections.update',
                'collections.delete',
                'products.view',
                'products.create',
                'products.update',
                'products.delete',
                'cms.view',
                'cms.create',
                'cms.update',
                'cms.delete',
                'cms.customize',
                'shipping_rates.view',
                'shipping_rates.create',
                'shipping_rates.update',
                'shipping_rates.delete',
                'discounts.view',
                'discounts.create',
                'discounts.update',
                'discounts.delete',
                'inventories.view',
                'inventory_transfers.view',
                'inventory_purchases.view',
            ],
        ],
        'inventory_user' => [
            'label' => 'Inventory User',
            'description' => 'Inventory write access plus catalog, customers, and orders view.',
            'permissions' => [
                'dashboard.view',
                'ai.chat.use',
                'analytics.view',
                'customers.view',
                'segments.view',
                'orders.view',
                'abandoned_checkouts.view',
                'collections.view',
                'products.view',
                'cms.view',
                'shipping_rates.view',
                'discounts.view',
                'inventories.view',
                'inventories.create',
                'inventories.update',
                'inventories.delete',
                'inventory_transfers.view',
                'inventory_transfers.create',
                'inventory_transfers.update',
                'inventory_transfers.approve',
                'inventory_transfers.cancel',
                'inventory_purchases.view',
                'inventory_purchases.create',
                'inventory_purchases.update',
                'inventory_purchases.receive',
                'inventory_purchases.cancel',
            ],
        ],
        'driver' => [
            'label' => 'Driver',
            'description' => 'Driver run shell only — view assigned orders.',
            'permissions' => [
                'orders.view',
            ],
        ],
    ],
];
