<?php

namespace App\Livewire;

use App\Models\CreditCardInvoice;
use App\Support\CreditCardCycle;
use App\Models\PaymentAgreement;
use App\Models\FinancialAccount;
use App\Models\PaymentPostponement;
use App\Models\RecurringBill;
use App\Models\ScheduledBill;
use App\Services\PayCreditCardInvoice;
use App\Services\CreatePaymentAgreement;
use App\Services\PayRecurringMonthlyBill;
use App\Services\PayScheduledBill;
use App\Services\PostponePayment;
use App\Support\FinancialBalance;
use App\Support\PaymentAgenda;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Payments extends Component
{
    public bool $agreementOpen = false;
    public array $agreementKeys = [];
    public string $agreementDescription = '';
    public string $agreementInstallmentAmount = 'R$ 0,00';
    public int $agreementInstallments = 1;
    public string $agreementFirstDue = '';
    public string $agreementNotes = '';
    public ?int $selectedAgreementId = null;

    public string $selectedMonth = '';
    public bool $paymentOpen = false;
    public string $selectedPayableKey = '';
    public string $paymentAccountId = '';
    public string $paymentAmount = 'R$ 0,00';
    public string $billTotalAmount = 'R$ 0,00';
    public bool $postponeOpen = false;
    public string $selectedPostponeKey = '';
    public string $postponeReason = '';
    public string $paidOn = '';

    public function mount(): void
    {
        $this->selectedMonth = now()->format('Y-m');
        $this->paidOn = now()->toDateString();
    }

    private function agenda(): array
    {
        $month = preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $this->selectedMonth)
            ? $this->selectedMonth
            : now()->format('Y-m');

        return app(PaymentAgenda::class)->forMonth((int) Auth::id(), $month);
    }

    public function startAgreement(?string $key = null): void
    {
        $rows = $this->agenda()['pending']->filter(
            fn ($row) => in_array($row['kind'], ['bill', 'recurring', 'card'], true)
        );

        $this->resetValidation();
        if ($key !== null) {
            abort_unless($rows->contains('key', $key), 404);
            $this->agreementKeys = [$key];
        } else {
            $this->agreementKeys = array_values(array_intersect($this->agreementKeys, $rows->pluck('key')->all()));
        }

        if (count($this->agreementKeys) === 0) {
            $this->addError('agreementSelection', 'Selecione ao menos uma conta para negociar.');
            return;
        }

        $selected = $rows->whereIn('key', $this->agreementKeys);
        if ($selected->contains(fn ($row) => $row['kind'] === 'card') && $selected->count() !== 1) {
            $this->addError('agreementSelection', 'Negocie uma fatura de cartão por vez, separada das outras contas.');
            return;
        }
        $this->agreementDescription = $selected->count() === 1
            ? 'Acordo · '.$selected->first()['description']
            : 'Acordo de contas ('.$selected->count().' compromissos)';
        $this->agreementInstallments = 1;
        $this->agreementInstallmentAmount = 'R$ '.FinancialBalance::formatted($selected->sum('amount_cents'));
        $cardRow = $selected->first(fn ($row) => $row['kind'] === 'card');
        if ($cardRow !== null) {
            $invoice = CreditCardInvoice::query()->where('user_id', Auth::id())
                ->with('card')->findOrFail($cardRow['id']);
            $this->agreementFirstDue = app(CreditCardCycle::class)->nextAgreementDue(
                $invoice->card, $invoice->due_on->toDateString()
            )->toDateString();
        } else {
            $this->agreementFirstDue = now()->toDateString();
        }
        $this->agreementNotes = '';
        $this->agreementOpen = true;
        $this->closePayment();
        $this->closePostpone();
    }

    public function closeAgreement(): void
    {
        $this->agreementOpen = false;
        $this->resetValidation();
    }

    private function agreementMoney(string $value, string $field): int
    {
        if (! preg_match('/^R\$\s*(?:\d{1,3}(?:\.\d{3})+|\d+),\d{2}$/D', $value)) {
            throw ValidationException::withMessages([$field => 'Informe um valor como R$ 125,50.']);
        }

        return (int) preg_replace('/\D/u', '', $value);
    }

    public function createAgreement(CreatePaymentAgreement $service): void
    {
        if (! $this->agreementOpen) {
            return;
        }

        $this->validate([
            'agreementKeys' => ['required', 'array', 'min:1', 'max:30'],
            'agreementKeys.*' => ['required', 'string', 'distinct', 'max:160'],
            'agreementDescription' => ['required', 'string', 'min:2', 'max:160'],
            'agreementInstallmentAmount' => ['required', 'string'],
            'agreementInstallments' => ['required', 'integer', 'between:1,60'],
            'agreementFirstDue' => ['required', 'date_format:Y-m-d'],
            'agreementNotes' => ['nullable', 'string', 'max:500'],
        ]);

        $service->execute(
            (int) Auth::id(), $this->agreementKeys, $this->selectedMonth,
            $this->agreementDescription,
            (int) $this->agreementInstallments,
            $this->agreementMoney($this->agreementInstallmentAmount, 'agreementInstallmentAmount'),
            $this->agreementFirstDue,
            $this->agreementNotes
        );

        $this->agreementKeys = [];
        $this->closeAgreement();
        session()->flash('success', 'Acordo criado. As contas originais foram substituídas por parcelas; nenhum saldo foi descontado.');
    }

    public function showAgreement(int $id): void
    {
        PaymentAgreement::query()->where('user_id', Auth::id())->findOrFail($id);
        $this->selectedAgreementId = $id;
    }

    public function closeAgreementDetails(): void
    {
        $this->selectedAgreementId = null;
    }

    public function goToMonth(string $month): void
    {
        if (preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $month)) {
            $this->selectedMonth = $month;
            $this->closePayment();
            $this->closePostpone();
            $this->closeAgreement();
            $this->agreementKeys = [];
        }
    }

    public function updatedSelectedMonth(): void
    {
        $this->closePayment();
        $this->closePostpone();
        $this->closeAgreement();
        $this->agreementKeys = [];
    }

    private function selectedEntry(): ?array
    {
        if ($this->selectedPayableKey === '') {
            return null;
        }

        return $this->agenda()['pending']->first(
            fn ($row) => $row['key'] === $this->selectedPayableKey
        );
    }

    public function openPayment(string $key): void
    {
        $row = $this->agenda()['pending']->first(fn ($item) => $item['key'] === $key);
        if ($row === null) {
            abort(404);
        }

        $this->resetValidation();
        $this->selectedPayableKey = $key;
        $this->paymentAmount = 'R$ '.FinancialBalance::formatted($row['amount_cents']);
        $this->billTotalAmount = 'R$ '.FinancialBalance::formatted(
            $row['amount_cents'] + ($row['paid_cents'] ?? 0)
        );
        $this->paidOn = now()->toDateString();

        $accounts = $this->agenda()['accounts']->where('active', true);
        $enough = $accounts->first(fn ($account) => $account['usable_cents'] >= $row['amount_cents']);
        $fallback = $accounts->first();
        $this->paymentAccountId = (string) ($enough['id'] ?? $fallback['id'] ?? '');
        $this->paymentOpen = true;
    }

    public function closePayment(): void
    {
        $this->paymentOpen = false;
        $this->selectedPayableKey = '';
        $this->resetValidation();
    }

    public function openPostpone(string $key): void
    {
        $row = $this->agenda()['pending']->first(fn ($item) => $item['key'] === $key);
        if ($row === null) {
            abort(404);
        }

        $this->closePayment();
        $this->resetValidation();
        $this->selectedPostponeKey = $key;
        $this->postponeReason = '';
        $this->postponeOpen = true;
    }

    public function closePostpone(): void
    {
        $this->postponeOpen = false;
        $this->selectedPostponeKey = '';
        $this->postponeReason = '';
        $this->resetValidation();
    }

    public function confirmPostpone(): void
    {
        if (! $this->postponeOpen || $this->selectedPostponeKey === '') {
            return;
        }

        $this->validate(['postponeReason' => ['nullable', 'string', 'max:500']]);
        try {
            app(PostponePayment::class)->execute(
                (int) Auth::id(), $this->selectedPostponeKey,
                $this->selectedMonth, 'manual', $this->postponeReason
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                $this->addError('postponeReason', implode(' ', $messages));
            }
            return;
        }

        $nextMonth = CarbonImmutable::parse($this->selectedMonth.'-01')->addMonth()->format('m/Y');
        $this->closePostpone();
        session()->flash('success', 'Não pagamento registrado. A pendência foi levada para '.$nextMonth.'.');
    }

    public function undoPostpone(int $eventId): void
    {
        $event = PaymentPostponement::query()
            ->where('user_id', Auth::id())
            ->where('source', 'manual')
            ->whereDate('from_month', $this->selectedMonth.'-01')
            ->findOrFail($eventId);

        $hasLater = PaymentPostponement::query()
            ->where('user_id', Auth::id())
            ->where('payable_key', $event->payable_key)
            ->whereDate('from_month', '>', $event->from_month->toDateString())
            ->exists();

        if ($hasLater) {
            $this->addError('postponeReason', 'Há uma decisão posterior para este compromisso.');
            return;
        }

        $event->delete();
        session()->flash('success', 'Adiamento desfeito. A pendência voltou para o mês original.');
    }

    private function moneyCents(string $text): int
    {
        if (! preg_match('/^R\$\s*(?:\d{1,3}(?:\.\d{3})+|\d+),\d{2}$/D', $text)) {
            throw ValidationException::withMessages([
                'paymentAmount' => 'Informe um valor como R$ 125,50.',
            ]);
        }

        $amount = (int) preg_replace('/\D/u', '', $text);
        if ($amount <= 0 || $amount > 99999999999) {
            throw ValidationException::withMessages([
                'paymentAmount' => 'O valor precisa ser maior que zero.',
            ]);
        }

        return $amount;
    }

    public function confirmPayment(): void
    {
        if (! $this->paymentOpen || $this->selectedPayableKey === '') {
            return;
        }

        $data = $this->validate([
            'paymentAccountId' => [
                'required', 'integer',
                Rule::exists('financial_accounts', 'id')
                    ->where('user_id', Auth::id())->where('active', true),
            ],
            'paymentAmount' => ['required', 'string'],
            'billTotalAmount' => ['required', 'string'],
            'paidOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'paymentAccountId.required' => 'Selecione a conta pagadora.',
            'paidOn.before_or_equal' => 'Informe uma data de pagamento já realizada.',
        ]);

        $row = $this->selectedEntry();
        if ($row === null) {
            $this->addError('paymentAmount', 'Este compromisso não está mais pendente. Atualize a relação.');
            return;
        }

        $cents = $this->moneyCents($data['paymentAmount']);
        $userId = (int) Auth::id();
        $accountId = (int) $data['paymentAccountId'];

        $totalCents = $row['kind'] === 'recurring'
            ? $this->moneyCents($data['billTotalAmount'])
            : $row['amount_cents'] + ($row['paid_cents'] ?? 0);
        $availableForThisBill = $totalCents - ($row['paid_cents'] ?? 0);

        if ($availableForThisBill <= 0 || $cents > $availableForThisBill) {
            $this->addError('paymentAmount', 'O valor ultrapassa o saldo em aberto do compromisso.');
            return;
        }

        // A saída financeira e o adiamento do saldo parcial precisam
        // acontecer na MESMA transação para não gerar pagamento sem
        // agendamento caso uma das operações falhe.
        $remaining = $availableForThisBill - $cents;
        try {
            DB::transaction(function () use ($row, $userId, $accountId, $data, $cents, $totalCents, $remaining): void {
                if ($row['kind'] === 'recurring') {
                    app(PayRecurringMonthlyBill::class)->execute(
                        $userId, (int) $row['id'], (string) $row['period'],
                        $totalCents, $accountId, $data['paidOn'], $cents
                    );
                } elseif ($row['kind'] === 'bill') {
                    app(PayScheduledBill::class)->execute(
                        $userId, (int) $row['id'], $accountId, $data['paidOn'], $cents
                    );
                } else {
                    app(PayCreditCardInvoice::class)->execute(
                        $userId, (int) $row['id'], $accountId, $cents, $data['paidOn']
                    );
                }

                if ($remaining > 0) {
                    app(PostponePayment::class)->execute(
                        $userId, $row['key'], $this->selectedMonth, 'partial'
                    );
                }
            }, 3);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                $this->addError('paymentAmount', implode(' ', $messages));
            }
            return;
        }

        $this->closePayment();
        session()->flash('success', $remaining > 0
            ? 'Pagamento parcial registrado. R$ '.FinancialBalance::formatted($remaining)
                .' seguem para o próximo mês.'
            : 'Pagamento confirmado. O saldo da conta foi atualizado.');
    }

    public function render()
    {
        $agenda = $this->agenda();
        $selectedRow = $this->paymentOpen ? $this->selectedEntry() : null;
        $postponeRow = $this->postponeOpen
            ? $agenda['pending']->first(fn ($row) => $row['key'] === $this->selectedPostponeKey)
            : null;

        $agreements = PaymentAgreement::query()
            ->where('user_id', Auth::id())
            ->with(['sources', 'creditCard', 'cardCharges.invoice', 'installments.partialPayments.expense'])
            ->orderByDesc('id')->get();
        $selectedAgreement = $this->selectedAgreementId
            ? $agreements->firstWhere('id', $this->selectedAgreementId) : null;
        $agreementableRows = $agenda['pending']->filter(fn ($row) =>
            in_array($row['kind'], ['bill', 'recurring', 'card'], true)
        );
        $selectedAgreementRows = $agreementableRows->whereIn('key', $this->agreementKeys);
        $agreementPrincipalCents = $selectedAgreementRows->sum('amount_cents');
        $isCardAgreement = $selectedAgreementRows->contains(fn ($row) => $row['kind'] === 'card');

        return view('livewire.payments', [
            'agreements' => $agreements,
            'selectedAgreement' => $selectedAgreement,
            'agreementableRows' => $agreementableRows,
            'agreementPrincipalCents' => $agreementPrincipalCents,
            'isCardAgreement' => $isCardAgreement,
            'agenda' => $agenda,
            'selectedRow' => $selectedRow,
            'postponeRow' => $postponeRow,
        ])->layout('layouts.app');
    }
}
