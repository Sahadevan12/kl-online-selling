<?php

namespace App\Livewire\Settings;

use App\Enums\Permission;
use App\Http\Requests\UpdateSettingsRequest;
use App\Services\SettingsService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Settings')]
class EditSettings extends Component
{
    public string $shop_name = '';

    public string $agency_number = '';

    public string $address = '';

    public string $phone = '';

    public string $upi_id = '';

    public string $upi_payee_name = '';

    public int|string $hold_minutes = 10;

    public int|string $reservation_hours = 4;

    public string $receipt_footer = '';

    public function mount(SettingsService $settings): void
    {
        $this->authorize(Permission::ManageSettings->value);

        foreach (array_keys(SettingsService::DEFAULTS) as $key) {
            $this->{$key} = $settings->get($key) ?? '';
        }
    }

    public function save(SettingsService $settings): void
    {
        $this->authorize(Permission::ManageSettings->value);

        $data = $this->validate(UpdateSettingsRequest::rulesArray(), UpdateSettingsRequest::messagesArray());

        $changes = $settings->set($data);

        if ($changes) {
            log_activity('settings.updated', null, ['changes' => $changes]);
        }

        $this->dispatch('notify', message: $changes ? 'Settings saved.' : 'No changes to save.', type: 'success');
    }

    public function render()
    {
        return view('livewire.settings.edit-settings');
    }
}
