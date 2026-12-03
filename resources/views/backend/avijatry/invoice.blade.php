@extends('backend.layout.main')
@section('content')
    <section>
        <div class="container-fluid">
            <div class="mt-3 pb-2 border-bottom">
                <div class="row">
                    <div class="col-md-12">
                        <h3 id="exampleModalLabel" class="modal-title text-center container-fluid">Pos</h3>
                    </div>
                    <div class="col-md-12 text-center">
                        <i style="font-size: 15px;">Purchase Details</i>
                    </div>
                </div>
            </div>
            <div id="purchase-content" class="modal-body">
                <strong>Date: </strong>
                {{ Carbon\Carbon::parse($invoice['created_at'])->format('d-m-Y') }}<br>
                <strong>Reference:</strong>
                {{ 'avijatry-' . $invoice['id'] }}<br>
                <strong>Purchase Status: </strong>
                {{ $invoice['retail_store_status'] }}<br><br>
                <div class="row">
                    <div class="col-md-6">
                        <strong>From:</strong>
                        @if ($warehouse)
                            <br>{{ $warehouse->name }}<br>{{ $warehouse->phone }}<br>{{ $warehouse->address }}
                        @endif
                    </div>
                </div>
            </div>
            <br>
            @php
                $hasMissingSizes = false;
                $missingShoeCodes = [];
                foreach ($invoice['invoice_entries'] ?? [] as $ent) {
                    $chkSizes = !empty($ent['invoice_sizes'])
                        ? $ent['invoice_sizes']
                        : (!empty($ent['shoe']['shoe_to_size'])
                            ? collect($ent['shoe']['shoe_to_size'])
                                ->where('reference_id', $invoice['id'])
                                ->where('type', 'sale')
                                ->all()
                            : []);
                    if (empty($chkSizes)) {
                        $hasMissingSizes = true;
                        $missingShoeCodes[] = $ent['shoe']['code'] ?? 'Item';
                    }
                }
            @endphp

            @if ($hasMissingSizes)
                <div class="alert alert-danger font-weight-bold p-3 mb-3 text-center" style="font-size: 15px; border-radius: 8px;">
                    <i class="fa fa-exclamation-triangle fa-lg mr-2"></i>
                    <strong>সতর্কবার্তা:</strong> এই চালানে হেড অফিস (Main Software) থেকে কোনো সাইজ চার্ট সেভ করা হয়নি (জুতা: {{ implode(', ', $missingShoeCodes) }})!
                    <br>
                    হেড অফিস সাইজ চার্ট সেভ না করা পর্যন্ত শোরুমে এই চালান অনুমোদন বা রিসিভ করা যাবে না। অনুগ্রহ করে হেড অফিসে যোগাযোগ করে সাইজ চার্ট আপডেট করতে বলুন।
                </div>
            @endif

            <form id="invoiceApproveForm" action="{{ route('invoice.approve', $invoice['id']) }}" method="POST">
                @csrf
                <table class="table table-bordered product-purchase-list">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Product</th>
                            <th>Qty</th>
                            <th style="width: 10%">Variant</th>
                            <th>Unit Cost</th>
                            <th>Tax</th>
                            <th>Discount</th>
                            <th>SubTotal</th>
                        </tr>
                    </thead>
                    <input type="hidden" name="invoice_id" value="{{ $invoice['id'] }}">
                    <tbody>
                        @php
                            $total_amount = 0;
                        @endphp
                        @forelse ($invoice['invoice_entries'] as $key => $entry)
                            @if ($purchase)
                                @php
                                    $pCode = 'A-' . $entry['shoe']['code'];
                                    $product = $products[$pCode] ?? App\Models\Product::where('code', $pCode)->first();
                                    $productPurchase = ($product && $purchase->productPurchases) ? $purchase->productPurchases->where('product_id', $product->id) : collect();
                                @endphp
                            @else
                                @php
                                    $productPurchase = null;
                                @endphp
                            @endif
                            <tr id="product-{{ $entry['shoe']['code'] }}">
                                <td><strong>{{ $key + 1 }}</strong></td>
                                <td>{{ $entry['shoe']['code'] }} [{{ $entry['shoe']['code'] }}]</td>
                                <td>{{ $entry['count'] }} Pair</td>
                                @php
                                    $sizesList = !empty($entry['invoice_sizes'])
                                        ? $entry['invoice_sizes']
                                        : collect($entry['shoe']['shoe_to_size'] ?? [])
                                            ->where('reference_id', $entry['invoice_id'])
                                            ->where('type', 'sale')
                                            ->filter(function($s) use ($entry) {
                                                return strtolower((string)($s['shoe_id'] ?? '')) == strtolower((string)($entry['shoe']['id'] ?? ''));
                                            })
                                            ->all();
                                    $totalQty = !empty($sizesList) ? collect($sizesList)->sum('quantity') : ($entry['count'] ?? 0);
                                @endphp
                                <td>
                                    @if (!empty($sizesList))
                                        <button type="button" class="btn btn-primary" data-toggle="modal"
                                            data-target="#variantModal{{ $key }}">
                                            Variant
                                        </button>
                                    @else
                                        <span class="badge badge-danger p-2" title="হেড অফিস থেকে সাইজ চার্ট সেভ করা হয়নি">সাইজ নেই</span>
                                    @endif
                                </td>
                                <td>{{ $entry['shoe']['retail_price'] }}</td>
                                <td>0(0%)</td>
                                <td>0</td>
                                <td> {{ $entry['shoe']['retail_price'] * $totalQty }}</td>


                            </tr>
                            <div class="modal fade" id="variantModal{{ $key }}" tabindex="-1" role="dialog"
                                aria-labelledby="exampleModalLabel" aria-hidden="true">
                                <div class="modal-dialog" role="document">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="exampleModalLabel">Variant</h5>
                                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                                <span aria-hidden="true">&times;</span>
                                            </button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="row">
                                                <div class="col-md-3">
                                                    <strong>Size</strong>
                                                </div>
                                                <div class="col-md-3">
                                                    <strong>Qty</strong>
                                                </div>
                                                <div class="col-md-3">
                                                    <strong>Qty Received</strong>
                                                </div>
                                                <div class="col-md-3">
                                                    <strong>Price</strong>
                                                </div>
                                            </div>
                                            @foreach ($sizesList as $shoe_to_size)
                                                @php
                                                    $sizeName = is_array($shoe_to_size['size'] ?? null) 
                                                        ? ($shoe_to_size['size']['name'] ?? '') 
                                                        : (is_object($shoe_to_size['size'] ?? null) ? ($shoe_to_size['size']->name ?? '') : '');
                                                    $pCode = 'A-' . $entry['shoe']['code'];
                                                    $product = $products[$pCode] ?? App\Models\Product::where('code', $pCode)->first();
                                                    if ($product) {
                                                        $colorName = $entry['shoe']['color']['name'] ?? '';
                                                        $expectedItemCode = $colorName ? ($colorName . '/' . $sizeName . '-' . $product->code) : ($sizeName . '-' . $product->code);
                                                        $productVariant = $product->productVariants ? $product->productVariants->where('item_code', $expectedItemCode)->first() : null;
                                                        if (!$productVariant) {
                                                            $productVariant = App\Models\ProductVariant::where('item_code', $expectedItemCode)->first();
                                                        }
                                                        if (!$productVariant) {
                                                            $fallbackCode = $sizeName . '-' . $product->code;
                                                            $productVariant = App\Models\ProductVariant::where('item_code', $fallbackCode)->first();
                                                        }
                                                        if ($productVariant && $productPurchase) {
                                                            $proPurchase = $productPurchase
                                                                ->where('variant_id', $productVariant->variant_id)
                                                                ->where('purchase_id', $purchase->id)
                                                                ->first();
                                                        } else {
                                                            $proPurchase = null;
                                                        }
                                                    } else {
                                                        $proPurchase = null;
                                                    }
                                                @endphp
                                                <div class="row mt-2">
                                                    <div class="col-md-3">
                                                        {{ $sizeName }}
                                                    </div>
                                                    <div class="col-md-3">
                                                        {{ $shoe_to_size['quantity'] }}
                                                    </div>
                                                    <div class="col-md-3">
                                                        <input type="hidden"
                                                            name="sent_quantity[{{ $entry['shoe']['code'] }}][{{ $sizeName }}]"
                                                            value="{{ $shoe_to_size['quantity'] }}">
                                                        <input type="number" step="any"
                                                            name="received_quantity[{{ $entry['shoe']['code'] }}][{{ $sizeName }}]"
                                                            class="form-control" required min="0"
                                                            max="{{ $shoe_to_size['quantity'] }}"
                                                            value="{{ $proPurchase ? $proPurchase->recieved : $shoe_to_size['quantity'] }}"
                                                            onkeyup="calculateTotal()" onchange="calculateTotal()">
                                                    </div>
                                                    <div class="col-md-3">
                                                        <input type="hidden"
                                                            name="retail_price[{{ $entry['shoe']['code'] }}][{{ $sizeName }}]"
                                                            value="{{ $entry['shoe']['retail_price'] }}">
                                                        <input type="number" readonly step="any"
                                                            name="price[{{ $entry['shoe']['code'] }}][{{ $sizeName }}]"
                                                            class="form-control" required min="0"
                                                            value="{{ $proPurchase ? $proPurchase->total : $entry['shoe']['retail_price'] * $shoe_to_size['quantity'] }}">
                                                    </div>
                                                    </div>
                                            @endforeach
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary"
                                                data-dismiss="modal">Close</button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        @empty
                            <tr>
                                <td colspan="8" class="text-center">No Data Found</td>
                            </tr>
                        @endforelse
                        <tr>
                            <td colspan="6"><strong>Total:</strong></td>
                            <td>0</td>
                            <td class="total_amount">{{ $invoice['total_amount'] }}</td>
                            <input type="hidden" name="total_amount" value="{{ $invoice['total_amount'] }}">
                        </tr>
                        <tr>
                            <td colspan="7"><strong>Order Tax:</strong></td>
                            <td class="total_tax">(+)0(0%)</td>
                        </tr>
                        <tr>
                            <td colspan="7"><strong>Order Commission:</strong></td>
                            <td class="total_commission">(-){{ $invoice['total_commission'] }}</td>
                        </tr>
                        <tr>
                            <td colspan="7"><strong>Order Discount:</strong></td>
                            <td class="total_discount">(-){{ $invoice['discount'] }}</td>
                        </tr>
                        <tr>
                            <td colspan="7"><strong>Shipping Cost:</strong></td>
                            <td class="total_transport">(+){{ $invoice['transport'] }}</td>
                        </tr>
                        <tr>
                            <td colspan="7"><strong>Grand Total:</strong></td>
                            <td class="grand_total">{{ $invoice['total_receivable'] }}</td>
                            <input type="hidden" name="grand_total" value="{{ $invoice['total_receivable'] }}">
                        </tr>
                        <tr>
                            <td colspan="7"><strong>Paid Amount:</strong></td>
                            <td>
                                <input type="number" step="any" name="paid_amount" class="form-control" required
                                    min="0"
                                    value="{{ $purchase ? $purchase->paid_amount : 0 }}"
                                    onkeyup="dueCalculation()" onchange="dueCalculation()">
                            </td>
                        </tr>
                        <tr>
                            <td colspan="7"><strong>Due:</strong></td>
                            <td class="total_due">{{ $purchase ? ($invoice['total_receivable'] - $purchase->paid_amount) : $invoice['total_receivable'] }}</td>
                        </tr>
                        @if ($invoice['gift_transactions'])
                            <tr class="text-center">
                                <th colspan="8">Gift Details</th>
                            </tr>
                            <tr>
                                <th colspan="6">Gift</th>
                                <th>Qty</th>
                                <th>Qty Received</th>
                            </tr>
                            @foreach ($invoice['gift_transactions'] as $gift_transaction)
                                @php
                                    $gift = isset($gifts[$gift_transaction['id']]) ? $gifts[$gift_transaction['id']] : null;
                                @endphp
                                <tr>
                                    <td colspan="6">{{ $gift_transaction['gift']['name'] }}</td>
                                    <td>{{ $gift_transaction['count'] }}</td>
                                    <td>
                                        <input type="number" step="any"
                                            name="gift_quantity_received[{{ $gift_transaction['id'] }}]"
                                            class="form-control" required min="0"
                                            max="{{ $gift_transaction['count'] }}"
                                            value="{{ $gift ? $gift->quantity_received : $gift_transaction['count'] }}">
                                    </td>
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="8">
                                <label for="note">Note:</label>
                                <textarea name="note" id="note" class="form-control" rows="2" placeholder="Write note here...">{{ $purchase->note ?? '' }}</textarea>
                            </td>
                        </tr>
                        <tr class="text-center">
                            <td colspan="8">
                                @if ($hasMissingSizes)
                                    <button type="button" class="btn btn-secondary font-weight-bold" onclick="alert('সতর্কবার্তা: এই চালানে হেড অফিস সাইজ চার্ট সেভ করেনি। সাইজ চার্ট ছাড়া শোরুমে চালান রিসিভ/বিল করা যাবে না। অনুগ্রহ করে হেড অফিসে যোগাযোগ করুন।');">
                                        <i class="fa fa-ban mr-1"></i> সাইজ চার্ট ছাড়া অনুমোদন বন্ধ
                                    </button>
                                @else
                                    @if ($invoice['retail_store_status'] == 'Pending')
                                        <button type="submit" class="btn btn-success">Approve</button>
                                    @else
                                        <button type="submit" class="btn btn-success">Update</button>
                                    @endif
                                @endif
                                <a href="{{ route('invoices.index') }}" class="btn btn-danger">Back</a>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </form>
        </div>
    </section>

    <!-- Progress Modal -->
    <div class="modal fade" id="approveProgressModal" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content" style="border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.25); border: none;">
                <div class="modal-body text-center p-4">
                    <div class="mb-3">
                        <i class="fa fa-spinner fa-spin fa-3x text-primary" id="progressIcon"></i>
                    </div>
                    <h4 class="mb-2 font-weight-bold" id="progressTitle">ইনভয়েস অনুমোদন হচ্ছে...</h4>
                    <p class="text-muted mb-3" id="progressSubtitle" style="font-size: 14px;">অনুগ্রহ করে অপেক্ষা করুন</p>
                    
                    <div class="progress" style="height: 24px; border-radius: 12px; background-color: #e9ecef; overflow: hidden;">
                        <div id="approveProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success font-weight-bold" 
                             role="progressbar" style="width: 0%; font-size: 13px; line-height: 24px; transition: width 0.3s ease;">
                            0%
                        </div>
                    </div>
                    
                    <div class="mt-3 text-secondary font-italic" id="progressStep" style="font-size: 13px;">
                        ১/৩: Avijatry সার্ভারের সাথে সংযোগ ও ডাটা যাচাই...
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        $(document).ready(function() {
            subTotalCalculation();
            dueCalculation();
        });

        function calculateTotal() {
            let $input = $(document.activeElement);
            let inputName = $input.attr('name');
            let inputValue = parseFloat($input.val());
            // Prevent negative value and max value
            if (inputValue < 0) {
                $input.val(0);
                inputValue = 0;
            }

            let max = parseFloat($input.attr('max'));
            if (inputValue > max) {
                $input.val(max);
                inputValue = max;
            }

            let matches = inputName.match(/\[([^\]]+)\]/g);
            let shoeId = matches[0].replace(/[\[\]]/g, '');
            let sizeId = matches[1].replace(/[\[\]]/g, '');


            let $retailPriceInput = $(`input[name="retail_price[${shoeId}][${sizeId}]"]`);
            let retailPriceValue = parseFloat($retailPriceInput.val());
            let totalPrice = inputValue * retailPriceValue;

            let $totalPriceInput = $(`input[name="price[${shoeId}][${sizeId}]"]`);
            $totalPriceInput.val(totalPrice);

            subTotalCalculation();
        }

        function subTotalCalculation() {
            //get all shoe id
            let shoeIds = [];
            $('input[name^="received_quantity"]').each(function() {
                let matches = $(this).attr('name').match(/\[([^\]]+)\]/);
                if (matches) {
                    let shoeId = matches[1];
                    if (!shoeIds.includes(shoeId)) {
                        shoeIds.push(shoeId);
                    }
                }
            });

            $.each(shoeIds, function(index, shoeId) {
                let total = 0;
                $(`input[name^="price[${shoeId}]"]`).each(function() {
                    total += parseFloat($(this).val());
                });

                let $totalTd = $(`#product-${shoeId} td:last-child`);
                $totalTd.text(total);
            });

            let subTotal = 0;
            $(`input[name^="price"]`).each(function() {
                subTotal += parseFloat($(this).val());
            });

            if (subTotal <= 0) {
                subTotal = @php echo $invoice['total_amount'] ?? 0; @endphp;
            }
            $('.total_amount').text(subTotal);
            $('input[name="total_amount"]').val(subTotal);
            let totalCommission = parseFloat($('.total_commission').text().replace('(-)', ''));
            let totalDiscount = parseFloat($('.total_discount').text().replace('(-)', ''));
            let totalTransport = parseFloat($('.total_transport').text().replace('(+)', ''));
            let grandTotal = subTotal + totalTransport - totalCommission - totalDiscount;

            $('.grand_total').text(grandTotal);
            $('input[name="grand_total"]').val(grandTotal);
            $('input[name="paid_amount"]').attr('max', grandTotal);
            dueCalculation();
        }

        function dueCalculation() {
            let grandTotal = parseFloat($('.grand_total').text()) || 0;
            let paidAmount = parseFloat($('input[name="paid_amount"]').val()) || 0;
            if (paidAmount < 0) {
                paidAmount = 0;
                $('input[name="paid_amount"]').val(0);
            }
            let due = grandTotal - paidAmount;
            $('.total_due').text(due);
        }

        $('#invoiceApproveForm').on('submit', function(e) {
            e.preventDefault();
            
            var form = $(this);
            var submitBtn = form.find('button[type="submit"]');
            var formData = new FormData(this);
            
            submitBtn.prop('disabled', true);
            $('#approveProgressModal').modal('show');
            
            var progress = 10;
            var $progressBar = $('#approveProgressBar');
            var $progressStep = $('#progressStep');
            var $progressTitle = $('#progressTitle');
            var $progressSubtitle = $('#progressSubtitle');
            var $progressIcon = $('#progressIcon');
            
            function updateProgress(percent, stepText) {
                $progressBar.css('width', percent + '%').text(percent + '%');
                if (stepText) {
                    $progressStep.text(stepText);
                }
            }
            
            updateProgress(15, '১/৩: Avijatry সার্ভারের সাথে সংযোগ ও ডাটা যাচাই...');
            
            var progressTimer = setInterval(function() {
                if (progress < 40) {
                    progress += 5;
                    updateProgress(progress, '১/৩: Avijatry সার্ভারের সাথে সংযোগ ও ডাটা যাচাই...');
                } else if (progress < 70) {
                    progress += 3;
                    updateProgress(progress, '২/৩: প্রডাক্ট, ইমেজ ও স্টক ডাটাবেজে সংরক্ষণ...');
                } else if (progress < 90) {
                    progress += 1;
                    updateProgress(progress, '৩/৩: চূড়ান্ত অনুমোদন নিশ্চিত করা হচ্ছে...');
                }
            }, 300);
            
            $.ajax({
                url: form.attr('action'),
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json'
                },
                success: function(response) {
                    clearInterval(progressTimer);
                    updateProgress(100, 'সম্পন্ন হয়েছে!');
                    $progressIcon.removeClass('fa-spinner fa-spin text-primary').addClass('fa-check-circle text-success');
                    $progressTitle.text('ইনভয়েস সফলভাবে অনুমোদিত হয়েছে!');
                    $progressSubtitle.text('রিডাইরেক্ট করা হচ্ছে...');
                    
                    setTimeout(function() {
                        window.location.href = response.redirect || "{{ route('invoices.index') }}";
                    }, 800);
                },
                error: function(xhr) {
                    clearInterval(progressTimer);
                    submitBtn.prop('disabled', false);
                    $('#approveProgressModal').modal('hide');
                    
                    var errorMsg = 'An error occurred during approval.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMsg = xhr.responseJSON.message;
                    }
                    alert(errorMsg);
                }
            });
        });
    </script>
@endpush
