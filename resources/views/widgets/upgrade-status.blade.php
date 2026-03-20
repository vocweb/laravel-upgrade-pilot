@php
    $widget = new \vocweb\UpgradePilot\Widgets\UpgradeStatusWidget();
    $data = $widget->getData();
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-base font-semibold">Upgrade Pilot</h3>
                @if($data['available'])
                    <p class="text-sm text-gray-500">
                        Laravel {{ $data['current_version'] }} → {{ $data['target_major'] }}.x
                    </p>
                @else
                    <p class="text-sm text-gray-400">Unable to analyze</p>
                @endif
            </div>
            @if($data['available'])
                <div class="text-right">
                    <span @class([
                        'text-2xl font-bold',
                        'text-green-600' => $data['color'] === 'success',
                        'text-yellow-600' => $data['color'] === 'warning',
                        'text-red-600' => $data['color'] === 'danger',
                        'text-gray-400' => $data['color'] === 'gray',
                    ])>
                        {{ $data['risk_score'] }}/10
                    </span>
                    <p class="text-xs text-gray-500 uppercase">{{ $data['risk_level'] }}</p>
                </div>
            @endif
        </div>

        @if($data['available'])
            <div class="grid grid-cols-3 gap-4 mt-4 text-sm">
                <div>
                    <span class="text-gray-500">Breaking</span>
                    <p class="font-semibold">{{ $data['breaking_changes'] }}</p>
                </div>
                <div>
                    <span class="text-gray-500">Packages</span>
                    <p class="font-semibold">{{ $data['package_issues'] }}</p>
                </div>
                <div>
                    <span class="text-gray-500">Auto-fix</span>
                    <p class="font-semibold">{{ $data['auto_fixable_percent'] }}%</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-gray-400">Effort: {{ $data['estimated_effort'] }}</p>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
