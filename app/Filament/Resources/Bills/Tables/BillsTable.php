<?php

namespace App\Filament\Resources\Bills\Tables;

use App\Models\Bill;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BillsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('provider')->badge()->searchable(),
                TextColumn::make('category')->toggleable(),
                TextColumn::make('amount')
                    ->money(fn (Bill $r) => $r->currency)
                    ->sortable(),
                TextColumn::make('cycle')->badge()->color('gray'),
                TextColumn::make('due_date')->date()->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'paid' => 'success',
                        'overdue' => 'danger',
                        default => 'warning',
                    })
                    ->sortable(),
                TextColumn::make('payments_count')->counts('payments')->label('Payments')->toggleable(),
                TextColumn::make('box_key')->label('Box')->toggleable(),
            ])
            ->defaultSort('due_date')
            ->recordActions([
                Action::make('recordPayment')
                    ->label('Record payment')
                    ->icon('heroicon-m-banknotes')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Bill $r) => "Log a {$r->currency} {$r->amount} payment and roll the due date forward one {$r->cycle}.")
                    ->action(fn (Bill $r) => $r->recordPayment((float) $r->amount, 'manual'))
                    ->successNotificationTitle('Payment recorded'),

                Action::make('payAtContabo')
                    ->label('Pay at Contabo')
                    ->icon('heroicon-m-credit-card')
                    ->color('info')
                    ->url(config('ops.contabo.portal_url'), shouldOpenInNewTab: true)
                    ->visible(fn (Bill $r) => $r->provider === 'contabo'),

                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
