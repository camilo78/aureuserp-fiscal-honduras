<div>
    @if ($applies)
        <x-filament::section
            :heading="$document ? $type->label() . ' ' . $document->number : 'Datos fiscales SAR'"
            icon="heroicon-o-document-check"
            collapsible
            :collapsed="false"
            class="mb-6"
        >
            @if ($document)
                <x-slot name="afterHeader">
                    <div class="flex items-center gap-2">
                        <x-filament::badge :color="$document->status->color()">
                            {{ $document->status->label() }}
                        </x-filament::badge>

                        <x-filament::button tag="a" :href="$pdfUrl" target="_blank" icon="heroicon-o-printer" size="sm">
                            Imprimir formato SAR
                        </x-filament::button>

                        @unless ($document->isVoided())
                            <x-filament::button color="danger" outlined size="sm" icon="heroicon-o-no-symbol"
                                x-on:click="$dispatch('open-modal', { id: 'fiscal-void-modal' })">
                                Anular
                            </x-filament::button>
                        @endunless
                    </div>
                </x-slot>

                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">CAI</dt>
                        <dd class="font-mono font-medium">{{ $document->cai }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">Fecha límite de emisión</dt>
                        <dd class="font-medium">{{ $document->cai_deadline_date->format('d/m/Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">Rango autorizado</dt>
                        <dd class="font-mono">{{ $document->range_from }} al {{ $document->range_to }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">Cliente</dt>
                        <dd class="font-medium">
                            {{ $document->customer_name }}
                            @if ($document->customer_rtn)
                                <span class="text-gray-500">· RTN {{ \Factunet\FiscalHonduras\Support\Rtn::format($document->customer_rtn) }}</span>
                            @endif
                        </dd>
                    </div>
                    @if ($document->reference_number)
                        <div class="sm:col-span-2">
                            <dt class="text-gray-500 dark:text-gray-400">Documento que ajusta</dt>
                            <dd class="font-mono">{{ $document->reference_number }} ({{ $document->reference_date?->format('d/m/Y') }}) · {{ $document->reason }}</dd>
                        </div>
                    @endif
                    @if ($document->isVoided())
                        <div class="sm:col-span-2">
                            <dt class="text-gray-500 dark:text-gray-400">Anulado</dt>
                            <dd>{{ $document->voided_at?->format('d/m/Y H:i') }} · {{ $document->void_reason }}</dd>
                        </div>
                    @endif
                </dl>

                <x-filament::modal id="fiscal-void-modal" width="lg" icon="heroicon-o-exclamation-triangle" icon-color="danger">
                    <x-slot name="heading">Anular {{ $document->number }}</x-slot>
                    <x-slot name="description">
                        El documento queda con la leyenda ANULADA y se conserva (art. 41). El número no se reutiliza y el asiento contable se cancela. Si la factura ya se cobró, emita una nota de crédito en su lugar.
                    </x-slot>

                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="voidReason" placeholder="Motivo de la anulación" />
                    </x-filament::input.wrapper>

                    <x-slot name="footerActions">
                        <x-filament::button color="danger" wire:click="void" wire:loading.attr="disabled" wire:target="void">
                            Anular documento
                        </x-filament::button>
                        <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'fiscal-void-modal' })">
                            Cancelar
                        </x-filament::button>
                    </x-slot>
                </x-filament::modal>
            @else
                <div class="space-y-4 text-sm">
                    <div class="grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-3">
                        <div>
                            <span class="text-gray-500 dark:text-gray-400">Documento:</span>
                            <span class="font-medium">{{ $type->value }} — {{ $type->label() }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400">Punto de emisión:</span>
                            <span class="font-medium">{{ $point?->display_name ?? 'Sin asociar' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400">CAI a usar:</span>
                            @if ($cai)
                                <span class="font-mono">{{ $cai->cai }}</span>
                                <span class="text-gray-500">(siguiente {{ $cai->formattedNumber($cai->nextNumber()) }}, vence {{ $cai->deadline_date->format('d/m/Y') }})</span>
                            @else
                                <span class="font-medium text-danger-600">ninguno vigente</span>
                            @endif
                        </div>
                    </div>

                    @if ($isDraft && $problems)
                        <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle" heading="Antes de confirmar falta:">
                            <x-slot name="description">
                                <ul class="list-disc space-y-1 ps-5">
                                    @foreach ($problems as $problem)
                                        <li>{{ $problem }}</li>
                                    @endforeach
                                </ul>
                            </x-slot>
                        </x-filament::callout>
                    @elseif ($isDraft)
                        <x-filament::callout color="success" icon="heroicon-o-check-circle" heading="Lista para emitir: al confirmar se asigna el número fiscal." />
                    @endif

                    @if ($isDraft)
                        <form wire:submit="saveDetail" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            @if ($isCreditNote)
                                <label class="sm:col-span-2 lg:col-span-4">
                                    <span class="mb-1 block font-medium">Motivo de la nota de crédito *</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="detail.reason" placeholder="Devolución, descuento posterior, error en precio…" />
                                    </x-filament::input.wrapper>
                                </label>
                            @else
                                <label class="flex items-center gap-2 sm:col-span-2 lg:col-span-4">
                                    <x-filament::input.checkbox wire:model="detail.is_final_consumer" />
                                    <span>Venta a consumidor final (sin crédito fiscal)</span>
                                </label>

                                <label>
                                    <span class="mb-1 block font-medium">Nombre a imprimir</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="detail.customer_name" placeholder="{{ $move->partner?->name }}" />
                                    </x-filament::input.wrapper>
                                </label>

                                <label>
                                    <span class="mb-1 block font-medium">Tipo de identificación</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input.select wire:model="detail.customer_id_type">
                                            <option value="">—</option>
                                            @foreach ($idTypes as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                </label>

                                <label>
                                    <span class="mb-1 block font-medium">Número de identificación</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="detail.customer_id_number" />
                                    </x-filament::input.wrapper>
                                </label>

                                <div class="hidden lg:block"></div>

                                <label>
                                    <span class="mb-1 block font-medium">Orden de Compra Exenta</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="detail.exempt_purchase_order" />
                                    </x-filament::input.wrapper>
                                </label>

                                <label>
                                    <span class="mb-1 block font-medium">Constancia Registro de Exonerados</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="detail.exonerated_registry" />
                                    </x-filament::input.wrapper>
                                </label>

                                <label>
                                    <span class="mb-1 block font-medium">Registro SAG</span>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="detail.sag_registry" />
                                    </x-filament::input.wrapper>
                                </label>
                            @endif

                            <div class="flex items-end sm:col-span-2 lg:col-span-4">
                                <x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled" wire:target="saveDetail">
                                    Guardar datos fiscales
                                </x-filament::button>
                            </div>
                        </form>
                    @endif
                </div>
            @endif
        </x-filament::section>
    @endif
</div>
