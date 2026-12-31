<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

class MenuRegistry
{
    /** @var array<string, array{key: string, label: string, route: string, icon: string, permission: ?string, order: int, mobilePrimary: bool}> */
    private array $items = [];

    /**
     * @param  array{key: string, label: string, route: string, icon: string, permission?: ?string, order?: int, mobilePrimary?: bool}  $item
     */
    public function register(array $item): void
    {
        $this->items[$item['key']] = [
            'key' => $item['key'],
            'label' => $item['label'],
            'route' => $item['route'],
            'icon' => $item['icon'],
            'permission' => $item['permission'] ?? null,
            'order' => $item['order'] ?? 100,
            'mobilePrimary' => $item['mobilePrimary'] ?? false,
        ];
    }

    /** @return list<array{key: string, label: string, route: string, href: string, icon: string, order: int, mobilePrimary: bool}> */
    public function forUser(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return collect($this->items)
            ->filter(function (array $item) use ($user): bool {
                if (! Route::has($item['route'])) {
                    return false;
                }

                if ($item['permission'] !== null && ! $user->hasPermission($item['permission'])) {
                    return false;
                }

                return true;
            })
            ->sortBy('order')
            ->values()
            ->map(fn (array $item): array => [
                'key' => $item['key'],
                'label' => $item['label'],
                'route' => $item['route'],
                'href' => route($item['route'], absolute: false),
                'icon' => $item['icon'],
                'order' => $item['order'],
                'mobilePrimary' => $item['mobilePrimary'],
            ])
            ->all();
    }
}
