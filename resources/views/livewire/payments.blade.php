<div class="space-y-7">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-sm font-semibold text-sky-700">Controle de pagamentos</p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Pagamentos</h1>
            <p class="mt-2 text-sm text-slate-500">Confira o dinheiro disponível e quite seus compromissos.</p>
        </div>
        <div>
            <label for="payments-month" class="mb-1 block text-xs font-semibold text-slate-500">Mês de referência</label>
            <input id="payments-month" type="month" wire:model.change.live="selectedMonth"
                class="rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
        </div>
    </div>

    @if (session()->has('success'))
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid gap-3 md:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-600">Recebimentos do mês</p>
            <p class="mt-2 text-2xl font-semibold tabular-nums">R$ {{ \App\Support\FinancialBalance::formatted($agenda['income_cents']) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-600">Gastos já pagos no mês</p>
            <p class="mt-2 text-2xl font-semibold tabular-nums">R$ {{ \App\Support\FinancialBalance::formatted($agenda['paid_cents']) }}</p>
        </div>
        <div class="rounded-2xl border border-sky-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-600">Disponível para pagar agora</p>
            <p class="mt-2 text-2xl font-semibold tabular-nums">R$ {{ \App\Support\FinancialBalance::formatted($agenda['available_cents']) }}</p>
        </div>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white px-4 py-4 shadow-sm sm:px-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-semibold">Saldo por conta</h2>
            <p class="text-xs text-slate-500">Pagamentos usam o saldo da conta escolhida.</p>
        </div>
        <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($agenda['accounts'] as $account)
                <div class="flex justify-between gap-3 rounded-xl bg-slate-50 px-3 py-3 text-sm" wire:key="payment-account-{{ $account['id'] }}">
                    <div class="min-w-0">
                        <p class="break-words font-medium">{{ $account['name'] }}</p>
                        @unless ($account['active'])
                            <p class="text-xs text-slate-500">Inativa · não disponível para pagamentos</p>
                        @endunless
                    </div>
                    <strong class="shrink-0 tabular-nums">
                        {{ $account['balance_cents'] < 0 ? 'Saldo a regularizar' : 'R$ '.\App\Support\FinancialBalance::formatted($account['balance_cents']) }}
                    </strong>
                </div>
            @empty
                <p class="text-sm text-slate-500">Cadastre uma conta financeira para começar.</p>
            @endforelse
        </div>
    </section>

    <section>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold">Compromissos para pagar</h2>
            <div class="text-right">
                <p class="text-sm font-semibold tabular-nums">
                    Para pagar neste mês: R$ {{ \App\Support\FinancialBalance::formatted($agenda['pending_cents']) }}
                </p>
                @if ($agenda['overdue_cents'] > 0)
                    <p class="text-xs font-medium text-amber-700">
                        Vencidos: R$ {{ \App\Support\FinancialBalance::formatted($agenda['overdue_cents']) }}
                    </p>
                @endif
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-100 bg-indigo-50/40 px-4 py-3">
            <div>
                <p class="text-sm font-semibold text-slate-900">Negociar pendências</p>
                <p class="text-xs text-slate-600">Selecione contas pendentes ou negocie uma fatura de cartão individualmente. Os acordos de cartão entram nas próximas faturas.</p>
            </div>
            <button type="button" wire:click="startAgreement" class="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800">
                Criar acordo com selecionadas
            </button>
        </div>
        @error('agreementSelection') <p class="mt-2 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
        <div class="mt-3 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="divide-y divide-slate-100">
                @forelse ($agenda['pending'] as $entry)
                    <div wire:key="due-{{ $entry['key'] }}"
                        class="grid min-w-0 grid-cols-1 gap-x-4 gap-y-3 px-4 py-4 text-sm lg:grid-cols-12 lg:items-center">
                        <div class="flex min-w-0 items-start gap-3 lg:col-span-4">
                            @if (in_array($entry['kind'], ['bill', 'recurring', 'card'], true) && ! str_contains($entry['detail'], 'Acordo · Parcela'))
                                <input type="checkbox" wire:model.live="agreementKeys" value="{{ $entry['key'] }}"
                                    aria-label="Selecionar {{ $entry['description'] }} para acordo"
                                    class="mt-1 h-4 w-4 shrink-0 accent-indigo-700">
                            @else
                                <span class="block h-4 w-4 shrink-0" aria-hidden="true"></span>
                            @endif
                            <div class="min-w-0">
                            <p class="break-words font-semibold text-slate-900">{{ $entry['description'] }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $entry['detail'] }}</p>
                            @if (($entry['paid_cents'] ?? 0) > 0)
                                <p class="mt-1 text-xs text-slate-500">
                                    Já pago: R$ {{ \App\Support\FinancialBalance::formatted($entry['paid_cents']) }}
                                </p>
                            @endif
                            </div>
                        </div>
                        <div class="min-w-0 text-xs lg:col-span-2">
                            <p class="text-slate-500">Vence {{ $entry['due_on']->format('d/m/Y') }}</p>
                            <p class="mt-1 font-semibold {{ $entry['status'] === 'Vencida' ? 'text-amber-700' : 'text-slate-600' }}">
                                {{ $entry['status'] }}
                            </p>
                        </div>
                        <strong class="whitespace-nowrap tabular-nums lg:col-span-2 lg:text-right">R$ {{ \App\Support\FinancialBalance::formatted($entry['amount_cents']) }}</strong>
                        <div class="flex min-w-0 flex-wrap items-center gap-2 lg:col-span-4 lg:justify-end">
                            <button type="button" wire:click="openPayment('{{ $entry['key'] }}')"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800">
                                Pagar
                            </button>
                            @if (in_array($entry['kind'], ['bill', 'recurring', 'card'], true) && ! str_contains($entry['detail'], 'Acordo · Parcela'))
                                <button type="button" wire:click="startAgreement('{{ $entry['key'] }}')"
                                    class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-800 hover:bg-indigo-100">Fazer acordo</button>
                            @endif
                            <button type="button" wire:click="openPostpone('{{ $entry['key'] }}')"
                                class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:bg-slate-100">
                                Não pagar neste mês
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-8 text-center text-sm text-slate-500">
                        <p>Nenhuma conta pendente até o mês selecionado. As contas mensais cadastradas aparecem automaticamente.</p>
                        <a href="{{ route('contas-fixas.index') }}"
                           class="mt-2 inline-flex rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                            Preparar contas mensais
                        </a>
                    </div>
                @endforelse
            </div>
        </div>
        @if ($agenda['postponed_this_month']->isNotEmpty())
            <div class="mt-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold">Não pagos neste mês — transferidos para o próximo</h3>
                @error('postponeReason')
                    <p role="alert" class="mt-2 text-xs text-red-600">{{ $message }}</p>
                @enderror
                <div class="mt-2 divide-y divide-slate-100">
                    @foreach ($agenda['postponed_this_month'] as $event)
                        <div wire:key="postponement-{{ $event->id }}"
                            class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                            <div>
                                <p class="font-medium">{{ $event->description }}</p>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $event->source === 'partial' ? 'Pagamento parcial' : 'Não pago' }}
                                    · Vai para {{ $event->to_month->format('m/Y') }}
                                    @if ($event->reason)
                                        · {{ $event->reason }}
                                    @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <strong class="tabular-nums">
                                    R$ {{ \App\Support\FinancialBalance::formatted(\App\Support\FinancialBalance::cents($event->remaining_amount)) }}
                                </strong>
                                @if ($event->source === 'manual')
                                    <button type="button" wire:click="undoPostpone({{ $event->id }})"
                                        class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium hover:bg-slate-100">
                                        Desfazer
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($agenda['next_card_due'] !== null)
            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <span>Próximo vencimento de cartão: {{ $agenda['next_card_due']->format('d/m/Y') }}</span>
                <button type="button" wire:click="goToMonth('{{ $agenda['next_card_due']->format('Y-m') }}')"
                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:bg-slate-100">
                    Ver mês
                </button>
            </div>
        @endif
    </section>

    <section>
        <h2 class="text-lg font-semibold">Movimentações confirmadas no mês</h2>
        <div class="mt-3 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="divide-y divide-slate-100">
                @forelse ($agenda['movements'] as $movement)
                    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm" wire:key="movement-{{ $loop->index }}">
                        <div class="min-w-0">
                            <p class="break-words font-medium">{{ $movement['description'] }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ \Carbon\CarbonImmutable::parse($movement['date'])->format('d/m/Y') }}
                                · {{ $movement['account'] }}
                                · {{ $movement['type'] }}
                            </p>
                        </div>
                        <strong class="shrink-0 tabular-nums">R$ {{ \App\Support\FinancialBalance::formatted($movement['amount_cents']) }}</strong>
                    </div>
                @empty
                    <p class="px-5 py-7 text-center text-sm text-slate-500">Nenhuma movimentação confirmada neste mês.</p>
                @endforelse
            </div>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">Acordos de pagamento</h2>
                <p class="mt-1 text-xs text-slate-500">Consulte o valor renegociado, as parcelas e o histórico. Pague cada parcela na relação de compromissos.</p>
            </div>
            <strong class="text-sm tabular-nums text-indigo-700">{{ $agreements->count() }} acordo(s)</strong>
        </div>
        <div class="mt-3 divide-y divide-slate-100">
            @forelse ($agreements as $agreement)
                @php
                    // Pagamentos de uma fatura também quitam compras normais; não
                    // atribuir automaticamente todo o valor pago ao acordo.
                    $agreementPaid = $agreement->credit_card_id ? null
                        : $agreement->installments->sum(fn ($installment) =>
                            \App\Support\FinancialBalance::cents($installment->amount) - $installment->remainingCents());
                    $agreementTotal = \App\Support\FinancialBalance::cents($agreement->total);
                @endphp
                <div wire:key="agreement-{{ $agreement->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="text-sm font-semibold">{{ $agreement->description }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $agreement->installments_count }} parcela(s) · {{ $agreement->credit_card_id ? 'Cartão: '.$agreement->creditCard?->name : $agreement->sources->count().' conta(s)' }} · Primeiro vencimento {{ $agreement->first_due_on->format('d/m/Y') }}</p>
                        <p class="mt-1 text-xs font-medium {{ $agreementPaid !== null && $agreementPaid >= $agreementTotal ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ $agreement->credit_card_id ? 'Parcelas incorporadas às faturas' : ($agreementPaid >= $agreementTotal ? 'Quitado' : 'Em andamento') }}
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="text-right">
                            <p class="text-sm font-semibold tabular-nums">R$ {{ \App\Support\FinancialBalance::formatted($agreementTotal) }}</p>
                            @if ($agreement->credit_card_id)
                                <p class="text-xs text-slate-500">Saldo atualizado nas faturas do cartão</p>
                            @else
                                <p class="text-xs text-slate-500">Em aberto: R$ {{ \App\Support\FinancialBalance::formatted(max(0, $agreementTotal - $agreementPaid)) }}</p>
                            @endif
                        </div>
                        <button type="button" wire:click="showAgreement({{ $agreement->id }})" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:bg-slate-100">Ver parcelas</button>
                    </div>
                </div>
            @empty
                <p class="py-4 text-sm text-slate-500">Nenhum acordo registrado.</p>
            @endforelse
        </div>
    </section>

    @if ($agreementOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-950/60 p-3 sm:p-4"
             style="scrollbar-width: none; -ms-overflow-style: none;">
            <div role="dialog" aria-modal="true" aria-labelledby="agreement-title"
                 class="my-auto w-full max-w-4xl overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 sm:px-6">
                    <div class="min-w-0">
                        <h2 id="agreement-title" class="text-lg font-semibold">Criar acordo de pagamento</h2>
                        <p class="text-xs text-slate-500">{{ count($agreementKeys) }} compromisso(s) selecionado(s)</p>
                    </div>
                    <button type="button" wire:click="closeAgreement" class="shrink-0 rounded-lg border border-slate-200 px-3 py-2 text-sm">Fechar</button>
                </div>
                <form wire:submit="createAgreement" class="space-y-3 px-4 py-4 sm:px-6">
                    <div class="grid gap-3 md:grid-cols-2">
                        <div>
                            <label for="agreement-description" class="mb-1 block text-sm font-semibold">Descrição do acordo</label>
                            <input id="agreement-description" wire:model="agreementDescription" required maxlength="160"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                            @error('agreementDescription') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="rounded-xl bg-indigo-50 px-4 py-2.5">
                            <p class="text-xs text-slate-600">Saldo original dos compromissos</p>
                            <p class="text-xl font-bold tabular-nums">R$ {{ \App\Support\FinancialBalance::formatted($agreementPrincipalCents) }}</p>
                            <div class="mt-1 max-h-16 overflow-y-auto text-xs text-slate-700" style="scrollbar-width: none;">
                                @foreach ($agreementableRows->whereIn('key', $agreementKeys) as $source)
                                    <p>{{ $source['description'] }} · R$ {{ \App\Support\FinancialBalance::formatted($source['amount_cents']) }}</p>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @if ($isCardAgreement)
                        <p class="rounded-lg border border-indigo-100 bg-indigo-50 px-3 py-2 text-xs text-indigo-900">Acordo de cartão: as parcelas serão incluídas nas próximas faturas do próprio cartão, sem duplicar a dívida original. O limite pode ficar negativo.</p>
                    @endif
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label for="agreement-installments" class="mb-1 block text-sm font-semibold">Quantidade de parcelas</label>
                            <input id="agreement-installments" wire:model.live="agreementInstallments" type="number" min="1" max="60"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                            @error('agreementInstallments') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="agreement-installment-value" class="mb-1 block text-sm font-semibold">Valor de cada parcela</label>
                            <input id="agreement-installment-value" wire:model.live.debounce.300ms="agreementInstallmentAmount"
                                data-money-mask inputmode="numeric"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm tabular-nums">
                            @error('agreementInstallmentAmount') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="agreement-first" class="mb-1 block text-sm font-semibold">Primeiro vencimento</label>
                            <input id="agreement-first" wire:model="agreementFirstDue" type="date" @readonly($isCardAgreement)
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                            @error('agreementFirstDue') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="agreement-notes" class="mb-1 block text-sm font-semibold">Credor / observações</label>
                            <input id="agreement-notes" wire:model="agreementNotes" type="text" maxlength="500"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                            @error('agreementNotes') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    @php
                        $partsPreview = max(1, min(60, (int) $agreementInstallments));
                        $installmentPreview = (int) preg_replace('/\D/u', '', $agreementInstallmentAmount);
                        $agreementTotalPreview = $partsPreview * $installmentPreview;
                        $agreementChargesPreview = $agreementTotalPreview - $agreementPrincipalCents;
                    @endphp
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-100 bg-indigo-50/40 px-4 py-3">
                        <div>
                            <p class="text-xs text-slate-600">Total negociado</p>
                            <p class="text-xl font-bold tabular-nums text-indigo-700">R$ {{ \App\Support\FinancialBalance::formatted($agreementTotalPreview) }}</p>
                        </div>
                        <div class="sm:text-right">
                            <p class="text-xs text-slate-600">{{ $agreementChargesPreview >= 0 ? 'Juros / mora / encargos incluídos' : 'Diferença abaixo do valor original' }}</p>
                            <p class="text-base font-semibold tabular-nums {{ $agreementChargesPreview >= 0 ? 'text-slate-800' : 'text-red-700' }}">R$ {{ \App\Support\FinancialBalance::formatted(abs($agreementChargesPreview)) }}</p>
                        </div>
                    </div>
                    @if ($agreementChargesPreview < 0)
                        <p class="text-xs text-red-700">O total das parcelas precisa cobrir o saldo original da dívida.</p>
                    @endif
                    @error('agreementSelection') <p class="text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                    <p class="text-xs text-slate-500">Confirme após fechar o acordo com o credor. As parcelas substituem as cobranças originais, sem descontar saldo agora.</p>
                    <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-3">
                        <button type="submit" wire:loading.attr="disabled" wire:target="createAgreement"
                            class="rounded-xl bg-indigo-700 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Confirmar acordo</button>
                        <button type="button" wire:click="closeAgreement" class="rounded-xl border border-slate-200 px-5 py-2.5 text-sm">Cancelar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($selectedAgreement)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3 sm:p-6">
            <div role="dialog" aria-modal="true" aria-labelledby="agreement-details-title"
                class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="agreement-details-title" class="text-lg font-semibold">{{ $selectedAgreement->description }}</h2>
                    <button type="button" wire:click="closeAgreementDetails" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">Fechar</button>
                </div>
                <p class="mt-2 text-xs text-slate-600">Original: R$ {{ \App\Support\FinancialBalance::formatted(\App\Support\FinancialBalance::cents($selectedAgreement->principal)) }} · Encargos: R$ {{ \App\Support\FinancialBalance::formatted(\App\Support\FinancialBalance::cents($selectedAgreement->total) - \App\Support\FinancialBalance::cents($selectedAgreement->principal)) }}</p>
                <div class="mt-4 space-y-2">
                    @foreach ($selectedAgreement->sources as $source)
                        <p class="text-xs text-slate-600">{{ $source->description }} · Original {{ $source->original_due_on->format('d/m/Y') }} · R$ {{ \App\Support\FinancialBalance::formatted(\App\Support\FinancialBalance::cents($source->outstanding_amount)) }}</p>
                    @endforeach
                </div>
                <div class="mt-4 divide-y divide-slate-100">
                    @if ($selectedAgreement->credit_card_id)
                        @foreach ($selectedAgreement->cardCharges as $part)
                            <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                                <div>
                                    <p class="font-medium">Parcela {{ $part->agreement_installment_number }}/{{ $selectedAgreement->installments_count }} · Fatura {{ $part->invoice?->due_on?->format('d/m/Y') }}</p>
                                    <p class="text-xs text-slate-500">Pagamento acompanhado pela fatura do cartão</p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <strong class="tabular-nums">R$ {{ \App\Support\FinancialBalance::formatted(\App\Support\FinancialBalance::cents($part->amount)) }}</strong>
                                    <a href="{{ route('cartoes.index', ['cartao' => $selectedAgreement->credit_card_id, 'fatura' => $part->credit_card_invoice_id]) }}"
                                        class="rounded-lg border border-indigo-200 px-3 py-2 text-xs font-semibold text-indigo-700">Ver fatura</a>
                                </div>
                            </div>
                        @endforeach
                    @else
                    @foreach ($selectedAgreement->installments as $part)
                        <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                            <div>
                                <p class="font-medium">Parcela {{ $part->agreement_installment_number }}/{{ $selectedAgreement->installments_count }} · {{ $part->due_on->format('d/m/Y') }}</p>
                                <p class="text-xs text-slate-500">{{ $part->remainingCents() === 0 ? 'Paga' : ($part->receivedCents() > 0 ? 'Parcial' : 'Pendente') }}</p>
                            </div>
                            <div class="text-right">
                                <p class="font-semibold tabular-nums">R$ {{ \App\Support\FinancialBalance::formatted(\App\Support\FinancialBalance::cents($part->amount)) }}</p>
                                <p class="text-xs text-slate-500">Restante: R$ {{ \App\Support\FinancialBalance::formatted($part->remainingCents()) }}</p>
                            </div>
                        </div>
                    @endforeach
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if ($paymentOpen && $selectedRow)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3 sm:p-6">
            <div role="dialog" aria-modal="true" aria-labelledby="pay-dialog-title"
                class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="pay-dialog-title" class="text-lg font-semibold">Registrar pagamento</h2>
                        <p class="mt-1 break-words text-sm text-slate-600">{{ $selectedRow['description'] }}</p>
                        <p class="mt-1 text-xs text-slate-500">Vencimento {{ $selectedRow['due_on']->format('d/m/Y') }}</p>
                    </div>
                    <button type="button" wire:click="closePayment"
                        class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium">Fechar</button>
                </div>
                <form wire:submit="confirmPayment" class="mt-5 space-y-4">
                    <div>
                        <label for="payment-account" class="mb-1 block text-sm font-semibold">Conta pagadora</label>
                        <select id="payment-account" wire:model="paymentAccountId" required
                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm">
                            <option value="">Selecione a conta</option>
                            @foreach ($agenda['accounts']->where('active', true) as $account)
                                <option value="{{ $account['id'] }}">
                                    {{ $account['name'] }} · R$ {{ \App\Support\FinancialBalance::formatted($account['usable_cents']) }}
                                </option>
                            @endforeach
                        </select>
                        @error('paymentAccountId') <p role="alert" class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    @if ($selectedRow['kind'] === 'recurring')
                        <div>
                            <label for="payment-total" class="mb-1 block text-sm font-semibold">Valor da conta neste mês</label>
                            <input id="payment-total" wire:model="billTotalAmount" data-money-mask inputmode="numeric"
                                autocomplete="off" required
                                class="w-full rounded-xl border border-slate-300 px-3 py-3 text-sm tabular-nums">
                            @error('billTotalAmount') <p role="alert" class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="payment-amount" class="mb-1 block text-sm font-semibold">Valor pago</label>
                            <input id="payment-amount" wire:model="paymentAmount" data-money-mask inputmode="numeric"
                                autocomplete="off" required
                                class="w-full rounded-xl border border-slate-300 px-3 py-3 text-sm tabular-nums">
                            @error('paymentAmount') <p role="alert" class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="payment-paid-on" class="mb-1 block text-sm font-semibold">Data do pagamento</label>
                            <input id="payment-paid-on" wire:model="paidOn" type="date" max="{{ now()->toDateString() }}" required
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm">
                            @error('paidOn') <p role="alert" class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <p class="text-xs text-slate-500">Se pagar apenas uma parte, o restante será transferido para o mês seguinte.</p>
                    <button type="submit" wire:loading.attr="disabled" wire:target="confirmPayment"
                        class="w-full rounded-xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white disabled:opacity-50">
                        Confirmar pagamento
                    </button>
                </form>
            </div>
        </div>
    @endif

    @if ($postponeOpen && $postponeRow)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-3 sm:p-6">
            <div role="dialog" aria-modal="true" aria-labelledby="postpone-dialog-title"
                class="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
                <h2 id="postpone-dialog-title" class="text-lg font-semibold">Não pagar neste mês?</h2>
                <p class="mt-3 text-sm text-slate-700">{{ $postponeRow['description'] }}</p>
                <p class="mt-1 text-lg font-semibold tabular-nums">
                    R$ {{ \App\Support\FinancialBalance::formatted($postponeRow['amount_cents']) }}
                </p>
                <p class="mt-2 text-sm text-slate-600">
                    A pendência será exibida no mês seguinte como dívida em aberto,
                    mantendo o vencimento original. Nenhum dinheiro sairá da conta.
                </p>
                <form wire:submit="confirmPostpone" class="mt-4 space-y-4">
                    <div>
                        <label for="postpone-reason" class="mb-1 block text-sm font-semibold">Observação (opcional)</label>
                        <textarea id="postpone-reason" wire:model="postponeReason" rows="2"
                            placeholder="Ex.: Vou pagar quando receber"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
                        @error('postponeReason') <p role="alert" class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" wire:click="closePostpone"
                            class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="confirmPostpone"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">
                            Confirmar não pagamento
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
