<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Brand;
use App\Models\Currency;
use App\Models\CustomField;
use App\Models\Payment;
use App\Models\PaymentWithCheque;
use App\Models\PaymentWithCreditCard;
use App\Models\PosSetting;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductPurchase;
use App\Models\ProductVariant;
use App\Models\Product_Warehouse;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\Unit;
use App\Models\Variant;
use App\Models\Warehouse;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseStatus;
use App\Repositories\Contracts\PurchaseRepositoryInterface;
use App\Repositories\Contracts\SupplierRepositoryInterface;
use App\Repositories\Contracts\WarehouseRepositoryInterface;
use App\Repositories\Contracts\TaxRepositoryInterface;
use App\Repositories\Contracts\UnitRepositoryInterface;
use App\Traits\TenantInfo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PurchaseService
{
    use TenantInfo;

    protected PurchaseRepositoryInterface $purchaseRepository;
    protected SupplierRepositoryInterface $supplierRepository;
    protected WarehouseRepositoryInterface $warehouseRepository;
    protected TaxRepositoryInterface $taxRepository;
    protected UnitRepositoryInterface $unitRepository;

    /**
     * PurchaseService constructor.
     *
     * @param PurchaseRepositoryInterface $purchaseRepository
     * @param SupplierRepositoryInterface $supplierRepository
     * @param WarehouseRepositoryInterface $warehouseRepository
     * @param TaxRepositoryInterface $taxRepository
     * @param UnitRepositoryInterface $unitRepository
     */
    public function __construct(
        PurchaseRepositoryInterface $purchaseRepository,
        SupplierRepositoryInterface $supplierRepository,
        WarehouseRepositoryInterface $warehouseRepository,
        TaxRepositoryInterface $taxRepository,
        UnitRepositoryInterface $unitRepository
    ) {
        $this->purchaseRepository = $purchaseRepository;
        $this->supplierRepository = $supplierRepository;
        $this->warehouseRepository = $warehouseRepository;
        $this->taxRepository = $taxRepository;
        $this->unitRepository = $unitRepository;
    }

    /**
     * Get summary data for purchase index.
     *
     * @param Request $request
     * @return array
     */
    public function getIndexFormData(Request $request): array
    {
        $warehouseId = $request->input('warehouse_id', 0);
        $purchaseStatus = $request->input('purchase_status', 0);
        $paymentStatus = $request->input('payment_status', 0);
        $brandId = $request->input('brand_id', 0);

        if ($request->input('starting_date')) {
            $startDate = $request->input('starting_date');
            $endDate = $request->input('ending_date');
        } else {
            $startDate = date("Y-m-d", strtotime('-1 year', strtotime(date('Y-m-d'))));
            $endDate = date("Y-m-d");
        }

        $posSetting = PosSetting::select('stripe_public_key')->latest()->first();
        $warehouses = Warehouse::where('is_active', true)->get();
        $accounts = Account::where('is_active', true)->get();
        $brands = Brand::where('is_active', true)->get();

        $customFields = CustomField::where([
            ['belongs_to', 'purchase'],
            ['is_table', true]
        ])->pluck('name');

        $fieldNames = [];
        foreach ($customFields as $fieldName) {
            $fieldNames[] = str_replace(" ", "_", strtolower($fieldName));
        }

        return [
            'warehouse_id'          => $warehouseId,
            'purchase_status'       => $purchaseStatus,
            'payment_status'        => $paymentStatus,
            'brand_id'              => $brandId,
            'starting_date'         => $startDate,
            'ending_date'           => $endDate,
            'lims_pos_setting_data' => $posSetting,
            'lims_warehouse_list'   => $warehouses,
            'lims_account_list'     => $accounts,
            'lims_brand_list'       => $brands,
            'custom_fields'         => $customFields,
            'field_name'            => $fieldNames,
        ];
    }

    /**
     * Process DataTables server-side response for purchase list.
     *
     * @param Request $request
     * @param array $allPermissions
     * @return array
     */
    public function getPurchaseDataTable(Request $request, array $allPermissions): array
    {
        $columns = [
            1 => 'created_at',
            2 => 'reference_no',
            5 => 'grand_total',
            6 => 'paid_amount',
        ];

        $filters = [
            'starting_date'   => $request->input('starting_date'),
            'ending_date'     => $request->input('ending_date'),
            'warehouse_id'    => $request->input('warehouse_id'),
            'purchase_status' => $request->input('purchase_status'),
            'payment_status'  => $request->input('payment_status'),
        ];

        $totalData = $this->purchaseRepository->countTotalPurchases($filters);
        $limit = ($request->input('length') != -1) ? (int) $request->input('length') : $totalData;
        $start = (int) $request->input('start');
        $orderColumn = $request->input('order.0.column');
        $order = $columns[$orderColumn] ?? 'created_at';
        $dir = $request->input('order.0.dir') ?? 'desc';
        $searchValue = $request->input('search.value');

        $customFields = CustomField::where([
            ['belongs_to', 'purchase'],
            ['is_table', true]
        ])->pluck('name');

        $fieldNames = [];
        foreach ($customFields as $fieldName) {
            $fieldNames[] = str_replace(" ", "_", strtolower($fieldName));
        }

        $purchases = $this->purchaseRepository->getFilteredPurchasesForDataTable($start, $limit, $order, $dir, $filters, $searchValue, $fieldNames);
        $totalFiltered = $this->purchaseRepository->countFilteredPurchasesForDataTable($filters, $searchValue);

        $purchaseIds = $purchases->pluck('id')->toArray();
        $productPurchases = DB::table('product_purchases')
            ->whereIn('purchase_id', $purchaseIds)
            ->selectRaw('purchase_id, SUM(qty) as total_qty, SUM(qty * selling_price) as selling_price')
            ->groupBy('purchase_id')
            ->get()
            ->keyBy('purchase_id');

        $returnedAmounts = DB::table('return_purchases')
            ->whereIn('purchase_id', $purchaseIds)
            ->selectRaw('purchase_id, SUM(grand_total) as returned_amount')
            ->groupBy('purchase_id')
            ->pluck('returned_amount', 'purchase_id');

        $decimal = (int) (config('decimal') ?: 2);
        $data = [];
        foreach ($purchases as $key => $purchase) {
            $nestedData = [];
            $nestedData['id'] = $purchase->id;
            $nestedData['key'] = $key;
            $dateFormat = config('date_format') ?: 'd-m-Y';
            $nestedData['date'] = date($dateFormat, strtotime($purchase->created_at));
            $nestedData['reference_no'] = $purchase->reference_no;

            if ($purchase->supplier_id) {
                $supplier = $purchase->supplier;
                $nestedData['supplier'] = $supplier ? ($supplier->name . ' (' . $supplier->company_name . ')') : 'N/A';
            } else {
                $nestedData['supplier'] = 'N/A';
            }

            $nestedData['purchase_status'] = PurchaseStatus::tryFrom((int) $purchase->status)?->badge() ?? '';
            $nestedData['payment_status'] = PaymentStatus::tryFrom((int) $purchase->payment_status)?->badge() ?? '';

            $totalQty = $productPurchases[$purchase->id]->total_qty ?? 0;
            $sellingPrice = $productPurchases[$purchase->id]->selling_price ?? 0;
            $returnedAmount = $returnedAmounts[$purchase->id] ?? 0;

            $nestedData['total_qty'] = number_format((float) $totalQty, $decimal, '.', '');
            $nestedData['selling_price'] = number_format((float) $sellingPrice, $decimal);
            $nestedData['grand_total'] = number_format((float) $purchase->grand_total, $decimal);
            $nestedData['returned_amount'] = number_format((float) $returnedAmount, $decimal);
            $nestedData['paid_amount'] = number_format((float) $purchase->paid_amount, $decimal);
            $nestedData['due'] = number_format((float) ($purchase->grand_total - $returnedAmount - $purchase->paid_amount), $decimal);

            foreach ($fieldNames as $fieldName) {
                $nestedData[$fieldName] = $purchase->$fieldName;
            }

            $options = '<div class="btn-group">
                        <button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">' . trans("file.action") . '
                          <span class="caret"></span>
                          <span class="sr-only">Toggle Dropdown</span>
                        </button>
                        <ul class="dropdown-menu edit-options dropdown-menu-right dropdown-default" user="menu">
                            <li>
                                <button type="button" class="btn btn-link view"><i class="fa fa-eye"></i> ' . trans('file.View') . '</button>
                            </li>';

            if (in_array("purchases-edit", $allPermissions)) {
                $options .= '<li>
                    <a href="' . route('purchases.edit', $purchase->id) . '" class="btn btn-link"><i class="dripicons-document-edit"></i> ' . trans('file.edit') . '</a>
                    </li>';
            }
            if (in_array("purchase-payment-index", $allPermissions)) {
                $options .= '<li>
                    <button type="button" id="view-payment" data-id="' . $purchase->id . '" class="btn btn-link"><i class="fa fa-eye"></i> ' . trans('file.View Payment') . '</button>
                    </li>';
            }
            if (in_array("purchase-payment-add", $allPermissions)) {
                $options .= '<li>
                    <button type="button" id="add-payment" data-id="' . $purchase->id . '" class="btn btn-link" data-toggle="modal" data-target="#add-payment"><i class="fa fa-plus"></i> ' . trans('file.Add Payment') . '</button>
                    </li>';
            }
            if (in_array("purchases-delete", $allPermissions)) {
                $options .= \Form::open(["route" => ["purchases.destroy", $purchase->id], "method" => "DELETE"]) . '
                        <li>
                          <button type="submit" class="btn btn-link" onclick="return confirmDelete()"><i class="dripicons-trash"></i> ' . trans("file.delete") . '</button>
                        </li>' . \Form::close();
            }

            $options .= '</ul></div>';
            $nestedData['options'] = $options;

            $nestedData['purchase'] = [
                '[ "' . date($dateFormat, strtotime($purchase->created_at)) . '"',
                ' "' . $purchase->reference_no . '"',
                ' "' . $purchase->status . '"',
                ' "' . $purchase->id . '"',
                ' "' . ($purchase->supplier ? $purchase->supplier->name : 'N/A') . '"',
                ' "' . ($purchase->supplier ? $purchase->supplier->company_name : 'N/A') . '"',
                ' "' . ($purchase->supplier ? ($purchase->supplier->email . '<br>' . $purchase->supplier->phone_number . '<br>' . $purchase->supplier->address . ', ' . $purchase->supplier->city) : 'N/A') . '"',
                ' "' . ($purchase->warehouse ? $purchase->warehouse->name : 'N/A') . '"',
                ' "' . ($purchase->warehouse ? $purchase->warehouse->phone : 'N/A') . '"',
                ' "' . preg_replace('/\s+/S', " ", (string) ($purchase->warehouse ? $purchase->warehouse->address : 'N/A')) . '"',
                ' ""',
                ' ""',
                ' ""',
                ' "' . $purchase->total_tax . '"',
                ' "' . $purchase->total_discount . '"',
                ' "' . $purchase->total_cost . '"',
                ' "' . $purchase->order_tax . '"',
                ' "' . $purchase->order_tax_rate . '"',
                ' "' . $purchase->order_discount . '"',
                ' "' . $purchase->shipping_cost . '"',
                ' "' . $purchase->grand_total . '"',
                ' "' . $purchase->paid_amount . '"',
                ' "' . preg_replace('/\s+/S', " ", (string) $purchase->note) . '"',
                ' "' . ($purchase->user ? $purchase->user->name : 'N/A') . '"',
                ' "' . ($purchase->user ? $purchase->user->email : 'N/A') . '"',
                ' "' . ($purchase->document ?: '') . '" ]'
            ];

            $data[] = $nestedData;
        }

        return [
            "draw"            => intval($request->input('draw')),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        ];
    }

    /**
     * Get data required for create purchase form.
     *
     * @return array
     */
    public function getCreateFormData(): array
    {
        $lims_supplier_list = $this->supplierRepository->getActiveSuppliers();
        $lims_warehouse_list = $this->warehouseRepository->getActiveWarehouses();
        $lims_tax_list = $this->taxRepository->getActiveTaxes();
        $custom_fields = CustomField::where('belongs_to', 'purchase')->get();
        $lims_product_list_without_variant = Product::ActiveStandard()->select('id', 'name', 'code')->whereNull('is_variant')->get();
        $lims_product_list_parent_variant = Product::ActiveStandard()->select('id', 'name', 'code')->whereNotNull('is_variant')->get();
        $lims_product_list_with_variant = Product::join('product_variants', 'products.id', '=', 'product_variants.product_id')
            ->ActiveStandard()
            ->whereNotNull('is_variant')
            ->select('products.id', 'products.name', 'product_variants.item_code')
            ->orderBy('position')
            ->get();
        $currency = Currency::where('is_active', true)->where('exchange_rate', 1)->first()
            ?? Currency::where('is_active', true)->first()
            ?? Currency::first();
        $currency_list = Currency::where('is_active', true)->get();

        return compact(
            'lims_supplier_list',
            'lims_warehouse_list',
            'lims_tax_list',
            'custom_fields',
            'lims_product_list_without_variant',
            'lims_product_list_parent_variant',
            'lims_product_list_with_variant',
            'currency',
            'currency_list'
        );
    }

    /**
     * Create a new purchase transaction.
     *
     * @param array $requestData
     * @param UploadedFile|null $document
     * @return Purchase
     */
    public function createPurchase(array $requestData, ?UploadedFile $document): Purchase
    {
        $data = $requestData;
        $data['user_id'] = Auth::id();

        if (isset($data['created_at'])) {
            $data['created_at'] = date("Y-m-d H:i:s", strtotime($data['created_at']));
        } else {
            $data['created_at'] = date("Y-m-d H:i:s");
        }

        if ($document) {
            $ext = pathinfo($document->getClientOriginalName(), PATHINFO_EXTENSION);
            $documentName = date("Ymdhis");
            if (!config('database.connections.saas_landlord')) {
                $documentName = $documentName . '.' . $ext;
                $document->move(public_path('documents/purchase'), $documentName);
            } else {
                $documentName = $this->getTenantId() . '_' . $documentName . '.' . $ext;
                $document->move(public_path('documents/purchase'), $documentName);
            }
            $data['document'] = $documentName;
        }

        if (!isset($data['reference_no'])) {
            $data['reference_no'] = 'pr-' . date("Ymd") . '-' . date("his");
        }

        return DB::transaction(function () use ($data) {
            $purchase = $this->purchaseRepository->create($data);

            // Custom fields
            $customFieldData = [];
            $customFields = CustomField::where('belongs_to', 'purchase')->select('name', 'type')->get();
            foreach ($customFields as $customField) {
                $fieldName = str_replace(' ', '_', strtolower($customField->name));
                if (isset($data[$fieldName])) {
                    if ($customField->type == 'checkbox' || $customField->type == 'multi_select') {
                        $customFieldData[$fieldName] = implode(",", $data[$fieldName]);
                    } else {
                        $customFieldData[$fieldName] = $data[$fieldName];
                    }
                }
            }
            if (count($customFieldData)) {
                DB::table('purchases')->where('id', $purchase->id)->update($customFieldData);
            }

            $productIds = $data['product_id'] ?? [];
            $isPack = $data['is_pack'] ?? [];
            $imeiNumbers = $data['imei_number'] ?? [];
            $productCodes = $data['product_code'] ?? [];
            $qtys = $data['qty'] ?? [];
            $recieveds = $data['recieved'] ?? [];
            $purchaseUnits = $data['purchase_unit'] ?? [];
            $purchaseUnitIds = $data['purchase_unit_id'] ?? [];
            $netUnitCosts = $data['net_unit_cost'] ?? [];
            $discounts = $data['discount'] ?? [];
            $taxRates = $data['tax_rate'] ?? [];
            $taxes = $data['tax'] ?? [];
            $totals = $data['subtotal'] ?? [];
            $batchNos = $data['batch_no'] ?? [];
            $expiredDates = $data['expired_date'] ?? [];
            $sellingPrices = $data['selling_price'] ?? [];

            foreach ($productIds as $i => $id) {
                $product = Product::find($id);
                if (!$product) {
                    continue;
                }

                $purchaseUnit = null;
                if (!empty($purchaseUnitIds[$i])) {
                    $purchaseUnit = Unit::find($purchaseUnitIds[$i]);
                } elseif (!empty($purchaseUnits[$i])) {
                    $purchaseUnit = Unit::where('unit_name', $purchaseUnits[$i])->first();
                }
                if (!$purchaseUnit) {
                    $purchaseUnit = Unit::find($product->purchase_unit_id ?: $product->unit_id);
                }

                $qty = $qtys[$i] ?? 0;
                $recieved = $recieveds[$i] ?? 0;

                if ($purchaseUnit) {
                    if ($purchaseUnit->operator == '*') {
                        $quantity = $recieved * $purchaseUnit->operation_value;
                    } elseif ($purchaseUnit->operator == '/') {
                        $quantity = $recieved / $purchaseUnit->operation_value;
                    } else {
                        $quantity = $recieved;
                    }
                } else {
                    $quantity = $recieved;
                }

                if (($sellingPrices[$i] ?? 0) > 0) {
                    $product->price = $sellingPrices[$i];
                    $product->save();
                }

                $productBatchId = null;
                if ($product->is_batch && !empty($batchNos[$i])) {
                    $productBatch = ProductBatch::firstOrNew([
                        'product_id' => $id,
                        'batch_no'   => $batchNos[$i]
                    ]);
                    $productBatch->expired_date = $expiredDates[$i] ?? null;
                    $productBatch->qty += $quantity;
                    $productBatch->save();
                    $productBatchId = $productBatch->id;
                }

                $productVariantId = null;
                if ($product->is_variant) {
                    $productVariant = ProductVariant::where([
                        ['product_id', $id],
                        ['item_code', $productCodes[$i]]
                    ])->first();
                    if ($productVariant) {
                        $productVariant->qty += $quantity;
                        $productVariant->save();
                        $productVariantId = $productVariant->variant_id;
                    }
                }

                if ($product->is_diffPrice && isset($data['warehouse_id'])) {
                    $productWarehouse = Product_Warehouse::where('product_id', $id)
                        ->where('warehouse_id', $data['warehouse_id'])
                        ->where('variant_id', $productVariantId)
                        ->first();
                    if ($productWarehouse && ($sellingPrices[$i] ?? 0) > 0) {
                        $productWarehouse->price = $sellingPrices[$i];
                        $productWarehouse->save();
                    }
                }

                if ($data['status'] == 1) {
                    $product->qty += $quantity;
                    $product->save();

                    $productWarehouse = Product_Warehouse::where('product_id', $id)
                        ->where('warehouse_id', $data['warehouse_id'])
                        ->where('variant_id', $productVariantId)
                        ->where('product_batch_id', $productBatchId)
                        ->first();

                    if ($productWarehouse) {
                        $productWarehouse->qty += $quantity;
                    } else {
                        $productWarehouse = new Product_Warehouse();
                        $productWarehouse->product_id = $id;
                        $productWarehouse->warehouse_id = $data['warehouse_id'];
                        $productWarehouse->qty = $quantity;
                        $productWarehouse->product_batch_id = $productBatchId;
                        $productWarehouse->variant_id = $productVariantId;
                    }

                    if (!empty($imeiNumbers[$i])) {
                        $productWarehouse->imei_number = $imeiNumbers[$i];
                    }
                    $productWarehouse->save();
                }

                ProductPurchase::create([
                    'purchase_id'      => $purchase->id,
                    'product_id'       => $id,
                    'product_batch_id' => $productBatchId,
                    'variant_id'       => $productVariantId,
                    'imei_number'      => $imeiNumbers[$i] ?? null,
                    'qty'              => $qty,
                    'recieved'         => $recieved,
                    'purchase_unit_id' => $purchaseUnit ? $purchaseUnit->id : ($purchaseUnitIds[$i] ?? 0),
                    'net_unit_cost'    => $netUnitCosts[$i] ?? 0,
                    'discount'         => $discounts[$i] ?? 0,
                    'tax_rate'         => $taxRates[$i] ?? 0,
                    'tax'              => $taxes[$i] ?? 0,
                    'total'            => $totals[$i] ?? 0,
                    'is_pack'          => $isPack[$i] ?? 0,
                    'selling_price'    => $sellingPrices[$i] ?? 0,
                ]);
            }

            return $purchase;
        });
    }

    /**
     * Get data required for edit purchase form.
     *
     * @param int|string $id
     * @return array
     */
    public function getEditFormData($id): array
    {
        $lims_supplier_list = $this->supplierRepository->getActiveSuppliers();
        $lims_warehouse_list = $this->warehouseRepository->getActiveWarehouses();
        $lims_tax_list = $this->taxRepository->getActiveTaxes();
        $lims_product_purchase_data = ProductPurchase::with(['product.productVariants', 'unit', 'variant', 'productBatch'])->where('purchase_id', $id)->get();
        $lims_purchase_data = $this->purchaseRepository->find($id);
        $custom_fields = CustomField::where('belongs_to', 'purchase')->get();
        $all_units = $this->unitRepository->getActiveUnits();
        $all_taxes = $lims_tax_list;
        $lims_product_list_without_variant = Product::ActiveStandard()->select('id', 'name', 'code')->whereNull('is_variant')->get();
        $lims_product_list_parent_variant = Product::ActiveStandard()->select('id', 'name', 'code')->whereNotNull('is_variant')->get();
        $lims_product_list_with_variant = Product::join('product_variants', 'products.id', '=', 'product_variants.product_id')
            ->ActiveStandard()
            ->whereNotNull('is_variant')
            ->select('products.id', 'products.name', 'product_variants.item_code')
            ->orderBy('position')
            ->get();

        return compact(
            'lims_supplier_list',
            'lims_warehouse_list',
            'lims_tax_list',
            'lims_product_purchase_data',
            'lims_purchase_data',
            'custom_fields',
            'all_units',
            'all_taxes',
            'lims_product_list_without_variant',
            'lims_product_list_parent_variant',
            'lims_product_list_with_variant'
        );
    }

    /**
     * Update an existing purchase transaction.
     *
     * @param int|string $id
     * @param array $requestData
     * @param UploadedFile|null $document
     * @return Purchase
     */
    public function updatePurchase($id, array $requestData, ?UploadedFile $document): Purchase
    {
        $purchase = $this->purchaseRepository->findOrFail($id);
        $data = $requestData;

        if (isset($data['created_at'])) {
            $data['created_at'] = date("Y-m-d H:i:s", strtotime($data['created_at']));
        }

        if ($document) {
            $ext = pathinfo($document->getClientOriginalName(), PATHINFO_EXTENSION);
            $documentName = date("Ymdhis");
            if (!config('database.connections.saas_landlord')) {
                $documentName = $documentName . '.' . $ext;
                $document->move(public_path('documents/purchase'), $documentName);
            } else {
                $documentName = $this->getTenantId() . '_' . $documentName . '.' . $ext;
                $document->move(public_path('documents/purchase'), $documentName);
            }
            $data['document'] = $documentName;
        }

        return DB::transaction(function () use ($id, $purchase, $data) {
            // Reverse previous received items from stock
            $oldProductPurchases = ProductPurchase::where('purchase_id', $id)->get();
            foreach ($oldProductPurchases as $oldItem) {
                $purchaseUnit = Unit::find($oldItem->purchase_unit_id);
                if ($purchaseUnit) {
                    if ($purchaseUnit->operator == '*') {
                        $oldQty = $oldItem->recieved * $purchaseUnit->operation_value;
                    } else {
                        $oldQty = $oldItem->recieved / $purchaseUnit->operation_value;
                    }
                } else {
                    $oldQty = $oldItem->recieved;
                }

                $product = Product::find($oldItem->product_id);
                if ($product && $purchase->status == 1) {
                    $product->qty -= $oldQty;
                    $product->save();

                    $productWarehouse = Product_Warehouse::where('product_id', $oldItem->product_id)
                        ->where('warehouse_id', $purchase->warehouse_id)
                        ->where('variant_id', $oldItem->variant_id)
                        ->where('product_batch_id', $oldItem->product_batch_id)
                        ->first();

                    if ($productWarehouse) {
                        $productWarehouse->qty -= $oldQty;
                        $productWarehouse->save();
                    }
                }

                if ($oldItem->variant_id) {
                    $productVariant = ProductVariant::where([
                        ['product_id', $oldItem->product_id],
                        ['variant_id', $oldItem->variant_id]
                    ])->first();
                    if ($productVariant) {
                        $productVariant->qty -= $oldQty;
                        $productVariant->save();
                    }
                }

                if ($oldItem->product_batch_id) {
                    $batch = ProductBatch::find($oldItem->product_batch_id);
                    if ($batch) {
                        $batch->qty -= $oldQty;
                        $batch->save();
                    }
                }

                $oldItem->delete();
            }

            $purchase->update($data);

            // Custom fields
            $customFieldData = [];
            $customFields = CustomField::where('belongs_to', 'purchase')->select('name', 'type')->get();
            foreach ($customFields as $customField) {
                $fieldName = str_replace(' ', '_', strtolower($customField->name));
                if (isset($data[$fieldName])) {
                    if ($customField->type == 'checkbox' || $customField->type == 'multi_select') {
                        $customFieldData[$fieldName] = implode(",", $data[$fieldName]);
                    } else {
                        $customFieldData[$fieldName] = $data[$fieldName];
                    }
                }
            }
            if (count($customFieldData)) {
                DB::table('purchases')->where('id', $purchase->id)->update($customFieldData);
            }

            // Insert new product purchases
            $productIds = $data['product_id'] ?? [];
            $isPack = $data['is_pack'] ?? [];
            $imeiNumbers = $data['imei_number'] ?? [];
            $productCodes = $data['product_code'] ?? [];
            $qtys = $data['qty'] ?? [];
            $recieveds = $data['recieved'] ?? [];
            $purchaseUnits = $data['purchase_unit'] ?? [];
            $purchaseUnitIds = $data['purchase_unit_id'] ?? [];
            $netUnitCosts = $data['net_unit_cost'] ?? [];
            $discounts = $data['discount'] ?? [];
            $taxRates = $data['tax_rate'] ?? [];
            $taxes = $data['tax'] ?? [];
            $totals = $data['subtotal'] ?? [];
            $batchNos = $data['batch_no'] ?? [];
            $expiredDates = $data['expired_date'] ?? [];
            $sellingPrices = $data['selling_price'] ?? [];

            foreach ($productIds as $i => $id) {
                $product = Product::find($id);
                if (!$product) {
                    continue;
                }

                $purchaseUnit = null;
                if (!empty($purchaseUnitIds[$i])) {
                    $purchaseUnit = Unit::find($purchaseUnitIds[$i]);
                } elseif (!empty($purchaseUnits[$i])) {
                    $purchaseUnit = Unit::where('unit_name', $purchaseUnits[$i])->first();
                }
                if (!$purchaseUnit) {
                    $purchaseUnit = Unit::find($product->purchase_unit_id ?: $product->unit_id);
                }

                $qty = $qtys[$i] ?? 0;
                $recieved = $recieveds[$i] ?? 0;

                if ($purchaseUnit) {
                    if ($purchaseUnit->operator == '*') {
                        $quantity = $recieved * $purchaseUnit->operation_value;
                    } elseif ($purchaseUnit->operator == '/') {
                        $quantity = $recieved / $purchaseUnit->operation_value;
                    } else {
                        $quantity = $recieved;
                    }
                } else {
                    $quantity = $recieved;
                }

                if (($sellingPrices[$i] ?? 0) > 0) {
                    $product->price = $sellingPrices[$i];
                    $product->save();
                }

                $productBatchId = null;
                if ($product->is_batch && !empty($batchNos[$i])) {
                    $productBatch = ProductBatch::firstOrNew([
                        'product_id' => $id,
                        'batch_no'   => $batchNos[$i]
                    ]);
                    $productBatch->expired_date = $expiredDates[$i] ?? null;
                    $productBatch->qty += $quantity;
                    $productBatch->save();
                    $productBatchId = $productBatch->id;
                }

                $productVariantId = null;
                if ($product->is_variant) {
                    $productVariant = ProductVariant::where([
                        ['product_id', $id],
                        ['item_code', $productCodes[$i]]
                    ])->first();
                    if ($productVariant) {
                        $productVariant->qty += $quantity;
                        $productVariant->save();
                        $productVariantId = $productVariant->variant_id;
                    }
                }

                if ($data['status'] == 1) {
                    $product->qty += $quantity;
                    $product->save();

                    $productWarehouse = Product_Warehouse::where('product_id', $id)
                        ->where('warehouse_id', $data['warehouse_id'])
                        ->where('variant_id', $productVariantId)
                        ->where('product_batch_id', $productBatchId)
                        ->first();

                    if ($productWarehouse) {
                        $productWarehouse->qty += $quantity;
                    } else {
                        $productWarehouse = new Product_Warehouse();
                        $productWarehouse->product_id = $id;
                        $productWarehouse->warehouse_id = $data['warehouse_id'];
                        $productWarehouse->qty = $quantity;
                        $productWarehouse->product_batch_id = $productBatchId;
                        $productWarehouse->variant_id = $productVariantId;
                    }

                    if (!empty($imeiNumbers[$i])) {
                        $productWarehouse->imei_number = $imeiNumbers[$i];
                    }
                    $productWarehouse->save();
                }

                ProductPurchase::create([
                    'purchase_id'      => $purchase->id,
                    'product_id'       => $id,
                    'product_batch_id' => $productBatchId,
                    'variant_id'       => $productVariantId,
                    'imei_number'      => $imeiNumbers[$i] ?? null,
                    'qty'              => $qty,
                    'recieved'         => $recieved,
                    'purchase_unit_id' => $purchaseUnit ? $purchaseUnit->id : ($purchaseUnitIds[$i] ?? 0),
                    'net_unit_cost'    => $netUnitCosts[$i] ?? 0,
                    'discount'         => $discounts[$i] ?? 0,
                    'tax_rate'         => $taxRates[$i] ?? 0,
                    'tax'              => $taxes[$i] ?? 0,
                    'total'            => $totals[$i] ?? 0,
                    'is_pack'          => $isPack[$i] ?? 0,
                    'selling_price'    => $sellingPrices[$i] ?? 0,
                ]);
            }

            return $purchase;
        });
    }

    /**
     * Add payment for a purchase.
     *
     * @param array $requestData
     * @param UploadedFile|null $chequeFile
     * @return Payment
     */
    public function addPayment(array $requestData, ?UploadedFile $chequeFile): Payment
    {
        $data = $requestData;
        if (empty($data['payment_reference'])) {
            $data['payment_reference'] = 'ppr-' . date("Ymd") . '-' . date("his");
        }

        $data['user_id'] = Auth::id();
        $data['change'] = $data['paying_amount'] - $data['amount'];

        $chequeName = null;
        $paymentMethod = PaymentMethod::tryFrom((int) $data['paid_by_id']);
        if ($paymentMethod === PaymentMethod::CHEQUE && $chequeFile) {
            $ext = pathinfo($chequeFile->getClientOriginalName(), PATHINFO_EXTENSION);
            $chequeName = date("Ymdhis") . '.' . $ext;
            $chequeFile->move(public_path('documents/cheque'), $chequeName);
        }

        return DB::transaction(function () use ($data, $paymentMethod, $chequeName) {
            $purchase = Purchase::findOrFail($data['purchase_id']);
            $purchase->paid_amount += $data['amount'];

            $balance = $purchase->grand_total - $purchase->paid_amount;
            if ($balance > 0 || $balance < 0) {
                $purchase->payment_status = PaymentStatus::PENDING->value;
            } elseif ($balance == 0) {
                $purchase->payment_status = PaymentStatus::DUE->value;
            }
            $purchase->save();

            $payment = Payment::create($data);

            $account = Account::find($data['account_id']);
            if ($account) {
                $account->total_balance -= $data['amount'];
                $account->save();
            }

            if ($paymentMethod === PaymentMethod::CREDIT_CARD) {
                // Credit Card
                PaymentWithCreditCard::create([
                    'payment_id'         => $payment->id,
                    'customer_id'        => $purchase->supplier_id,
                    'customer_stripe_id' => null,
                    'charge_id'          => null,
                ]);
            } elseif ($paymentMethod === PaymentMethod::CHEQUE && $chequeName) {
                // Cheque
                PaymentWithCheque::create([
                    'payment_id'    => $payment->id,
                    'cheque_no'     => $data['cheque_no'],
                    'cheque_file'   => $chequeName,
                ]);
            }

            return $payment;
        });
    }

    /**
     * Get payments for a purchase.
     *
     * @param int|string $purchaseId
     * @return array
     */
    public function getPaymentsByPurchaseId($purchaseId): array
    {
        $payments = Payment::where('purchase_id', $purchaseId)->get();
        $paymentDate = [];
        $paymentReference = [];
        $paidAmount = [];
        $payingMethod = [];
        $paymentId = [];
        $paymentNote = [];
        $chequeNo = [];
        $change = [];
        $payingAmount = [];
        $accountId = [];

        foreach ($payments as $payment) {
            $paymentDate[] = date(config('date_format'), strtotime($payment->created_at));
            $paymentReference[] = $payment->payment_reference;
            $paidAmount[] = $payment->amount;
            $change[] = $payment->change;
            $payingMethod[] = $payment->paying_method;
            $payingAmount[] = $payment->amount + $payment->change;
            $paymentId[] = $payment->id;
            $paymentNote[] = $payment->payment_note;
            $accountId[] = $payment->account_id;

            if ($payment->paying_method == 'Cheque') {
                $cheque = PaymentWithCheque::where('payment_id', $payment->id)->first();
                $chequeNo[] = $cheque ? $cheque->cheque_no : '';
            } else {
                $chequeNo[] = '';
            }
        }

        return [
            $paymentDate,
            $paymentReference,
            $paidAmount,
            $payingMethod,
            $paymentId,
            $paymentNote,
            $chequeNo,
            $change,
            $payingAmount,
            $accountId
        ];
    }

    /**
     * Update an existing payment.
     *
     * @param array $requestData
     * @param UploadedFile|null $chequeFile
     * @return Payment
     */
    public function updatePayment(array $requestData, ?UploadedFile $chequeFile): Payment
    {
        $data = $requestData;
        $chequeName = null;
        if ($data['edit_paid_by_id'] == 4 && $chequeFile) {
            $ext = pathinfo($chequeFile->getClientOriginalName(), PATHINFO_EXTENSION);
            $chequeName = date("Ymdhis") . '.' . $ext;
            $chequeFile->move(public_path('documents/cheque'), $chequeName);
        }

        return DB::transaction(function () use ($data, $chequeName) {
            $payment = Payment::findOrFail($data['payment_id']);
            $purchase = Purchase::findOrFail($payment->purchase_id);

            $purchase->paid_amount -= $payment->amount;
            $purchase->paid_amount += $data['edit_amount'];

            $balance = $purchase->grand_total - $purchase->paid_amount;
            if ($balance > 0 || $balance < 0) {
                $purchase->payment_status = 1;
            } elseif ($balance == 0) {
                $purchase->payment_status = 2;
            }
            $purchase->save();

            $account = Account::find($payment->account_id);
            if ($account) {
                $account->total_balance += $payment->amount;
                $account->save();
            }

            $payment->account_id = $data['edit_account_id'];
            $payment->amount = $data['edit_amount'];
            $payment->change = $data['edit_paying_amount'] - $data['edit_amount'];
            $payment->payment_note = $data['edit_payment_note'] ?? null;

            if ($data['edit_paid_by_id'] == 1) {
                $payment->paying_method = 'Cash';
            } elseif ($data['edit_paid_by_id'] == 2) {
                $payment->paying_method = 'Credit Card';
            } elseif ($data['edit_paid_by_id'] == 4) {
                $payment->paying_method = 'Cheque';
                if ($chequeName) {
                    $cheque = PaymentWithCheque::where('payment_id', $payment->id)->first();
                    if ($cheque) {
                        $cheque->cheque_no = $data['edit_cheque_no'];
                        $cheque->cheque_file = $chequeName;
                        $cheque->save();
                    } else {
                        PaymentWithCheque::create([
                            'payment_id'  => $payment->id,
                            'cheque_no'   => $data['edit_cheque_no'],
                            'cheque_file' => $chequeName,
                        ]);
                    }
                }
            }

            $payment->save();

            $newAccount = Account::find($data['edit_account_id']);
            if ($newAccount) {
                $newAccount->total_balance -= $data['edit_amount'];
                $newAccount->save();
            }

            return $payment;
        });
    }

    /**
     * Delete a payment.
     *
     * @param int|string $paymentId
     * @return bool
     */
    public function deletePayment($paymentId): bool
    {
        return DB::transaction(function () use ($paymentId) {
            $payment = Payment::findOrFail($paymentId);
            $purchase = Purchase::findOrFail($payment->purchase_id);
            $purchase->paid_amount -= $payment->amount;

            $balance = $purchase->grand_total - $purchase->paid_amount;
            if ($balance > 0 || $balance < 0) {
                $purchase->payment_status = 1;
            } elseif ($balance == 0) {
                $purchase->payment_status = 2;
            }
            $purchase->save();

            $account = Account::find($payment->account_id);
            if ($account) {
                $account->total_balance += $payment->amount;
                $account->save();
            }

            if ($payment->paying_method == 'Cheque') {
                $cheque = PaymentWithCheque::where('payment_id', $paymentId)->first();
                if ($cheque) {
                    @unlink(public_path('documents/cheque/' . $cheque->cheque_file));
                    $cheque->delete();
                }
            }

            return (bool) $payment->delete();
        });
    }

    /**
     * Delete a purchase and revert stock.
     *
     * @param int|string $id
     * @return bool
     */
    public function deletePurchase($id): bool
    {
        return DB::transaction(function () use ($id) {
            $purchase = Purchase::findOrFail($id);
            $productPurchases = ProductPurchase::where('purchase_id', $id)->get();

            foreach ($productPurchases as $item) {
                $purchaseUnit = Unit::find($item->purchase_unit_id);
                if ($purchaseUnit) {
                    if ($purchaseUnit->operator == '*') {
                        $quantity = $item->recieved * $purchaseUnit->operation_value;
                    } else {
                        $quantity = $item->recieved / $purchaseUnit->operation_value;
                    }
                } else {
                    $quantity = $item->recieved;
                }

                $product = Product::find($item->product_id);
                if ($product && $purchase->status == 1) {
                    $product->qty -= $quantity;
                    $product->save();

                    $productWarehouse = Product_Warehouse::where('product_id', $item->product_id)
                        ->where('warehouse_id', $purchase->warehouse_id)
                        ->where('variant_id', $item->variant_id)
                        ->where('product_batch_id', $item->product_batch_id)
                        ->first();

                    if ($productWarehouse) {
                        $productWarehouse->qty -= $quantity;
                        $productWarehouse->save();
                    }
                }

                if ($item->variant_id) {
                    $productVariant = ProductVariant::where([
                        ['product_id', $item->product_id],
                        ['variant_id', $item->variant_id]
                    ])->first();
                    if ($productVariant) {
                        $productVariant->qty -= $quantity;
                        $productVariant->save();
                    }
                }

                if ($item->product_batch_id) {
                    $batch = ProductBatch::find($item->product_batch_id);
                    if ($batch) {
                        $batch->qty -= $quantity;
                        $batch->save();
                    }
                }

                $item->delete();
            }

            $payments = Payment::where('purchase_id', $id)->get();
            foreach ($payments as $payment) {
                $account = Account::find($payment->account_id);
                if ($account) {
                    $account->total_balance += $payment->amount;
                    $account->save();
                }
                if ($payment->paying_method == 'Cheque') {
                    $cheque = PaymentWithCheque::where('payment_id', $payment->id)->first();
                    if ($cheque) {
                        @unlink(public_path('documents/cheque/' . $cheque->cheque_file));
                        $cheque->delete();
                    }
                }
                $payment->delete();
            }

            if ($purchase->document) {
                @unlink(public_path('documents/purchase/' . $purchase->document));
            }

            return (bool) $purchase->delete();
        });
    }

    /**
     * Delete multiple purchases by IDs.
     *
     * @param array $ids
     * @return bool
     */
    public function deleteMultiplePurchases(array $ids): bool
    {
        return DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $this->deletePurchase($id);
            }
            return true;
        });
    }

    /**
     * Import purchase from CSV wrapped in DB transaction.
     *
     * @param UploadedFile $upload
     * @param array $data
     * @param UploadedFile|null $document
     * @return Purchase
     */
    public function importPurchaseFromCsv(UploadedFile $upload, array $data, ?UploadedFile $document = null): Purchase
    {
        $ext = strtolower(pathinfo($upload->getClientOriginalName(), PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            throw new \Exception('Please upload a CSV file');
        }

        $fileHandle = fopen($upload->getRealPath(), 'r');
        if ($fileHandle === false) {
            throw new \Exception('Unable to open uploaded CSV file');
        }

        $products = [];
        $units = [];
        $taxes = [];
        $qty = [];
        $cost = [];
        $discount = [];

        try {
            $i = 0;
            while (($currentLine = fgetcsv($fileHandle)) !== false) {
                if ($currentLine && $i > 0) {
                    $product = Product::where([
                        ['code', $currentLine[0]],
                        ['is_active', true],
                    ])->first();
                    if (!$product) {
                        throw new \Exception('Product with this code ' . $currentLine[0] . ' does not exist!');
                    }

                    $unit = Unit::where('unit_code', $currentLine[2])->first();
                    if (!$unit) {
                        throw new \Exception('Purchase unit does not exist!');
                    }

                    if (strtolower($currentLine[5]) !== 'no tax') {
                        $tax = Tax::where('name', $currentLine[5])->first();
                        if (!$tax) {
                            throw new \Exception('Tax name does not exist!');
                        }
                        $taxRate = (float) $tax->rate;
                    } else {
                        $taxRate = 0.0;
                    }

                    $products[] = $product;
                    $units[] = $unit;
                    $taxes[] = $taxRate;
                    $qty[] = (float) $currentLine[1];
                    $cost[] = (float) $currentLine[3];
                    $discount[] = (float) $currentLine[4];
                }
                $i++;
            }
        } finally {
            fclose($fileHandle);
        }

        if (empty($products)) {
            throw new \Exception('CSV file contains no purchase items');
        }

        return DB::transaction(function () use ($data, $document, $products, $units, $taxes, $qty, $cost, $discount) {
            $data['reference_no'] = 'pr-' . date('Ymd') . '-' . date('his');
            $data['user_id'] = Auth::id();
            $data['shipping_cost'] = (float) ($data['shipping_cost'] ?? 0);
            $data['order_discount'] = (float) ($data['order_discount'] ?? 0);
            $data['order_tax_rate'] = (float) ($data['order_tax_rate'] ?? 0);
            $data['paid_amount'] = (float) ($data['paid_amount'] ?? 0);

            if ($document) {
                $docExt = strtolower($document->getClientOriginalExtension());
                if (!in_array($docExt, ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'csv', 'docx', 'xlsx', 'txt'], true)) {
                    throw new \Exception('Invalid document file extension');
                }
                $documentName = date('Ymdhis');
                $documentName = !config('database.connections.saas_landlord')
                    ? $documentName . '.' . $docExt
                    : $this->getTenantId() . '_' . $documentName . '.' . $docExt;
                $document->move('public/documents/purchase', $documentName);
                $data['document'] = $documentName;
            }

            $purchase = Purchase::create($data);
            $decimal = (int) config('decimal', 2);

            $totalQty = 0.0;
            $totalDiscount = 0.0;
            $totalTax = 0.0;
            $totalCost = 0.0;

            foreach ($products as $key => $product) {
                $taxRate = $taxes[$key];
                if ($product->tax_method == 1) {
                    $netUnitCost = $cost[$key] - $discount[$key];
                    $productTax = $netUnitCost * ($taxRate / 100) * $qty[$key];
                    $total = ($netUnitCost * $qty[$key]) + $productTax;
                } else {
                    $netUnitCost = (100 / (100 + $taxRate)) * ($cost[$key] - $discount[$key]);
                    $productTax = ($cost[$key] - $discount[$key] - $netUnitCost) * $qty[$key];
                    $total = ($cost[$key] - $discount[$key]) * $qty[$key];
                }

                if (($data['status'] ?? null) == 1) {
                    $unit = $units[$key];
                    if ($unit->operator === '*') {
                        $quantity = $qty[$key] * $unit->operation_value;
                    } elseif ($unit->operator === '/') {
                        $quantity = $qty[$key] / $unit->operation_value;
                    } else {
                        $quantity = $qty[$key];
                    }

                    $product->qty += $quantity;
                    $product->save();

                    $productWarehouse = Product_Warehouse::where([
                        ['product_id', $product->id],
                        ['warehouse_id', $data['warehouse_id']],
                    ])->first();

                    if ($productWarehouse) {
                        $productWarehouse->qty += $quantity;
                        $productWarehouse->save();
                    } else {
                        $productWarehouse = new Product_Warehouse();
                        $productWarehouse->product_id = $product->id;
                        $productWarehouse->warehouse_id = $data['warehouse_id'];
                        $productWarehouse->qty = $quantity;
                        $productWarehouse->save();
                    }
                }

                $productPurchase = new ProductPurchase();
                $productPurchase->purchase_id = $purchase->id;
                $productPurchase->product_id = $product->id;
                $productPurchase->qty = $qty[$key];
                $productPurchase->recieved = (($data['status'] ?? null) == 1) ? $qty[$key] : 0;
                $productPurchase->purchase_unit_id = $units[$key]->id;
                $productPurchase->net_unit_cost = number_format((float) $netUnitCost, $decimal, '.', '');
                $productPurchase->discount = $discount[$key] * $qty[$key];
                $productPurchase->tax_rate = $taxRate;
                $productPurchase->tax = number_format((float) $productTax, $decimal, '.', '');
                $productPurchase->total = number_format((float) $total, $decimal, '.', '');
                $productPurchase->save();

                $totalQty += $qty[$key];
                $totalDiscount += $discount[$key] * $qty[$key];
                $totalTax += (float) number_format((float) $productTax, $decimal, '.', '');
                $totalCost += (float) number_format((float) $total, $decimal, '.', '');
            }

            $purchase->item = count($products);
            $purchase->total_qty = $totalQty;
            $purchase->total_discount = $totalDiscount;
            $purchase->total_tax = $totalTax;
            $purchase->total_cost = $totalCost;
            $purchase->order_tax = ($totalCost - $data['order_discount']) * ($data['order_tax_rate'] / 100);
            $purchase->grand_total = ($totalCost + $purchase->order_tax + $data['shipping_cost']) - $data['order_discount'];
            $purchase->save();

            return $purchase;
        });
    }
}
