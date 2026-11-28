<?php

namespace App\Livewire\Settings;

use App\Enums\Permission;
use App\Http\Requests\UpdateSettingsRequest;
use App\Services\SettingsService;
use Livewire\Attributes\Locked;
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

    public bool $public_stock_enabled = false;

    /** Shown only; changed through regeneratePublicStockLink(). */
    #[Locked]
    public string $public_stock_token = '';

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

        // First time the customer stock link is switched on: give it a secret token.
        if ($this->public_stock_enabled && blank($settings->get('public_stock_token'))) {
            $this->public_stock_token = $settings->regeneratePublicStockToken();
            $changes['public_stock_token'] = ['from' => '', 'to' => '(new link)'];
        }

        if ($changes) {
            log_activity('settings.updated', null, ['changes' => $changes]);
        }

        $this->dispatch('notify', message: $changes ? 'Settings saved.' : 'No changes to save.', type: 'success');
    }

    /** Make a new link; every link shared before stops working. */
    public function regeneratePublicStockLink(SettingsService $settings): void
    {
        $this->authorize(Permission::ManageSettings->value);

        $this->public_stock_token = $settings->regeneratePublicStockToken();
        log_activity('settings.public_stock_link_reset');

        $this->dispatch('notify', message: 'New customer link created. Old links no longer work.');
    }

    public function render(SettingsService $settings)
    {
        return view('livewire.settings.edit-settings', [
            'publicStockUrl' => $settings->publicStockUrl(),
        ]);
    }
}
