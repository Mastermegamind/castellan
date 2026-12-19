<?php

namespace App\Filament\Resources\Bills\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class BillForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('provider')
                    ->required()
                    ->default('other'),
                TextInput::make('category'),
                TextInput::make('amount')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('currency')
                    ->required()
                    ->default('EUR'),
                TextInput::make('cycle')
                    ->required()
                    ->default('monthly'),
                DatePicker::make('due_date'),
                TextInput::make('status')
                    ->required()
                    ->default('due'),
                DateTimePicker::make('paid_at'),
                TextInput::make('box_key'),
                Textarea::make('notes')
                    ->columnSpanFull(),
            ]);
    }
}
