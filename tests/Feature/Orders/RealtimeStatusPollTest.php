<?php
it('polls order status views so updates appear without refresh', function () {
    $base = resource_path('views/livewire');
    expect(file_get_contents("$base/storefront/track-order.blade.php"))->toContain('wire:poll.5s.visible')
        ->and(file_get_contents("$base/storefront/account.blade.php"))->toContain('wire:poll.5s.visible')
        ->and(file_get_contents("$base/admin/orders/show.blade.php"))->toContain('wire:poll.10s.visible')
        ->and(file_get_contents("$base/admin/orders/index.blade.php"))->toContain('wire:poll.10s.visible')
        ->and(file_get_contents("$base/admin/orders/delivery-status.blade.php"))->toContain('wire:poll.10s.visible');
});
