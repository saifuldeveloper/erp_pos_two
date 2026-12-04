<?php

namespace App\Http\Controllers;

use App\Http\Requests\GiftCard\StoreGiftCardRequest;
use App\Http\Requests\GiftCard\UpdateGiftCardRequest;
use App\Models\GiftCard;
use App\Services\GiftCardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;

class GiftCardController extends Controller
{
    protected GiftCardService $giftCardService;

    public function __construct(GiftCardService $giftCardService)
    {
        $this->giftCardService = $giftCardService;
        $this->middleware('check_permission:unit|gift_card')->only(['index', 'deleteBySelection']);
    }

    public function index()
    {
        $indexData = $this->giftCardService->getIndexData();
        return view('backend.gift_card.index', $indexData);
    }

    public function generateCode()
    {
        return $this->giftCardService->generateCode();
    }

    public function store(StoreGiftCardRequest $request)
    {
        $this->giftCardService->createGiftCard($request->all());

        return redirect('gift_cards')->with('message', 'GiftCard created successfully');
    }

    public function edit($id)
    {
        return GiftCard::find($id);
    }

    public function update(UpdateGiftCardRequest $request, $id)
    {
        $this->giftCardService->updateGiftCard($request->gift_card_id, $request->all());

        return redirect('gift_cards')->with('message', 'GiftCard updated successfully');
    }

    public function recharge(Request $request, $id)
    {
        $this->giftCardService->rechargeGiftCard($request->all());

        return redirect('gift_cards')->with('message', 'GiftCard recharged successfully');
    }

    public function deleteBySelection(Request $request)
    {
        $giftCardIds = $request['gift_cardIdArray'] ?? [];
        $this->giftCardService->deleteMultipleGiftCards($giftCardIds);

        return 'Gift Card deleted successfully!';
    }

    public function destroy($id)
    {
        $this->giftCardService->deleteGiftCard($id);

        return redirect('gift_cards')->with('not_permitted', 'GiftCard deleted successfully');
    }
}
