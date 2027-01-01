<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Domain\Reporting\ReportExportService;
use App\Filament\Resources\ProductResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print_plu_list')
                ->label(app()->getLocale() === 'ckb' ? 'چاپکردنی لیستی PLU و بارکۆد' : 'Print PLU & Barcode List')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(static fn (): string => route('erp.products.plu-list'))
                ->openUrlInNewTab(),
            Action::make('export_plu_xlsx')
                ->label(app()->getLocale() === 'ckb' ? 'داگرتنی Excel (PLU و بارکۆد)' : 'Export Excel (PLU & Barcodes)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(static function (ReportExportService $exporter) {
                    $path = $exporter->generateXlsx('products_plu');

                    return response()->download($path, 'meron-products-plu-barcodes.xlsx')->deleteFileAfterSend(true);
                }),
            CreateAction::make(),
        ];
    }
}
