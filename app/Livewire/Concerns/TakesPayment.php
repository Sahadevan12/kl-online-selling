<?php

namespace App\Livewire\Concerns;

use App\Models\Draw;
use App\Payments\CashPayment;
use App\Payments\Contracts\PaymentMethod;
use App\Payments\ManualUpiPayment;
use App\Payments\PaymentMethodRegistry;
use Livewire\Attributes\Computed;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Payment step shared by the counter checkout and reservation conversion.
 * The using component must provide #[Computed] total(): string and draw(): ?Draw.
 * View: livewire/sell/partials/payment-fields.blade.php
 */
trait TakesPayment
{
    public string $method = 'cash';

    public string $cashReceived = '';

    public string $utr = '';

    abstract public function total(): string;

    abstract public function draw(): ?Draw;

    protected function initPaymentMethod(): void
    {
        $this->method = array_key_first(app(PaymentMethodRegistry::class)->available()) ?? 'cash';
    }

    /** @return array<string, PaymentMethod> */
    #[Computed]
    public function methods(): array
    {
        return app(PaymentMethodRegistry::class)->available();
    }

    #[Computed]
    public function change(): ?string
    {
        return CashPayment::change($this->total, $this->cashReceived);
    }

    #[Computed]
    public function upiQr(): ?string
    {
        if ($this->method !== 'upi_manual' || ! isset($this->methods['upi_manual']) || ! $this->draw) {
            return null;
        }

        /** @var ManualUpiPayment $upi */
        $upi = $this->methods['upi_manual'];

        return (string) QrCode::format('svg')->size(220)->margin(1)->errorCorrection('M')
            ->generate($upi->intentUri($this->total, "{$this->draw->draw_number} lottery tickets"));
    }

    public function updatedMethod(): void
    {
        $this->resetValidation(['cashReceived', 'utr', 'method']);
    }

    /** Quick cash buttons. */
    public function setCash(string $value): void
    {
        $this->cashReceived = $value;
    }

    /**
     * Validate the chosen method's input.
     *
     * @return array{0: PaymentMethod, 1: array<string, mixed>}|null
     */
    protected function validatedPayment(PaymentMethodRegistry $registry): ?array
    {
        if (! isset($this->methods[$this->method])) {
            $this->addError('method', 'Choose a payment method.');

            return null;
        }

        $method = $registry->get($this->method);
        $input = $this->validate($method->rules($this->total), [
            'cashReceived.gte' => 'Cash received must be at least '.inr($this->total).'.',
            'utr.regex' => 'The UTR is the 12-digit number shown in the UPI app.',
            'utr.unique' => 'This UTR was already used for another sale.',
        ]);

        return [$method, $input];
    }
}
