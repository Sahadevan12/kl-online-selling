<?php

namespace App\Livewire\Settings;

use App\Enums\Permission;
use App\Http\Requests\UpdateSettingsRequest;
use App\Services\SettingsService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Settings')]
class EditSettings extends Component
{
    use WithFileUploads;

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

    public string $shop_whatsapp = '';

    public string $shop_email = '';

    public string $shop_website = '';

    public string $about_text = '';

    /** all | weekly | bumper */
    public string $sells = 'all';

    /** Shown only; changed through the logo upload. */
    #[Locked]
    public string $logo_path = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $logo = null;

    /** Shown only; changed through the banner upload. */
    #[Locked]
    public string $banner_path = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $banner = null;

    public function saveLogo(SettingsService $settings): void
    {
        $this->authorize(Permission::ManageSettings->value);
        $this->validate(['logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000']]);

        $this->logo_path = $this->storeImage($settings, $this->logo, 'logo', 'logo_path');
        $this->logo = null;
        $this->dispatch('notify', message: 'Logo saved.');
    }

    public function removeLogo(SettingsService $settings): void
    {
        $this->authorize(Permission::ManageSettings->value);
        $this->logo_path = $this->forgetImage($settings, 'logo_path');
    }

    /** Wide hero image at the top of the customer page (about 2000 × 700). */
    public function saveBanner(SettingsService $settings): void
    {
        $this->authorize(Permission::ManageSettings->value);
        $this->validate(['banner' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072', 'dimensions:min_width=600,max_width=4000,max_height=2500']]);

        $this->banner_path = $this->storeImage($settings, $this->banner, 'banner', 'banner_path');
        $this->banner = null;
        $this->dispatch('notify', message: 'Banner saved.');
    }

    public function removeBanner(SettingsService $settings): void
    {
        $this->authorize(Permission::ManageSettings->value);
        $this->banner_path = $this->forgetImage($settings, 'banner_path');
    }

    /**
     * Stored under public/uploads (shared hosting can't use storage:link symlinks).
     *
     * @param  \Livewire\Features\SupportFileUploads\TemporaryUploadedFile  $file
     */
    private function storeImage(SettingsService $settings, $file, string $prefix, string $key): string
    {
        $dir = public_path('uploads');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $ext = strtolower($file->getClientOriginalExtension()) === 'jpeg' ? 'jpg' : strtolower($file->getClientOriginalExtension());
        $name = $prefix.'-'.now()->format('YmdHis').'.'.$ext;
        copy($file->getRealPath(), $dir.DIRECTORY_SEPARATOR.$name);

        $this->forgetImage($settings, $key);
        $settings->set([$key => 'uploads/'.$name]);
        log_activity("settings.{$prefix}_updated");

        return 'uploads/'.$name;
    }

    private function forgetImage(SettingsService $settings, string $key): string
    {
        $old = $settings->get($key);
        if ($old && str_starts_with($old, 'uploads/') && is_file(public_path($old))) {
            @unlink(public_path($old));
        }
        $settings->set([$key => '']);

        return '';
    }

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
