<?php

namespace App\Filament\Resources\ExpenseResource\Pages;

use App\Domain\Finance\ExpenseService;
use App\Filament\Resources\ExpenseResource;
use App\Models\Branch;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateExpense extends CreateRecord
{
    protected static string $resource = ExpenseResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        try {
            return app(ExpenseService::class)->recordExpense([
                'branch_id' => $branchId,
                'expense_category_id' => (int) $data['expense_category_id'],
                'description' => $data['description'],
                'currency_code' => $data['currency_code'] ?? 'IQD',
                'original_amount' => $data['original_amount'],
                'amount' => ($data['currency_code'] ?? 'IQD') === 'IQD' ? (int) $data['original_amount'] : 0,
                'expense_date' => $data['expense_date'],
                'payment_method' => $data['payment_method'] ?? 'cash',
                'financial_account_id' => (int) $data['financial_account_id'],
                'receipt_path' => $data['receipt_path'] ?? null,
                'notes' => $data['notes'] ?? null,
                'user_id' => auth()->id(),
            ]);
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('erp.messages.operation_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();

            throw new Halt;
        }
    }
}
