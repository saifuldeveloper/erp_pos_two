<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\GiftCard;
use App\Models\GiftCardRecharge;
use App\Models\User;
use App\Repositories\Contracts\GiftCardRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class GiftCardService
{
    protected GiftCardRepositoryInterface $giftCardRepository;

    /**
     * GiftCardService constructor.
     *
     * @param GiftCardRepositoryInterface $giftCardRepository
     */
    public function __construct(GiftCardRepositoryInterface $giftCardRepository)
    {
        $this->giftCardRepository = $giftCardRepository;
    }

    /**
     * Get index data for gift card view.
     *
     * @return array
     */
    public function getIndexData(): array
    {
        $lims_customer_list = Customer::where('is_active', true)->get();
        $lims_user_list = User::where('is_active', true)->get();
        $lims_gift_card_all = $this->giftCardRepository->getActiveGiftCards();

        return compact('lims_customer_list', 'lims_user_list', 'lims_gift_card_all');
    }

    /**
     * Generate unique numeric gift card code.
     *
     * @return string
     */
    public function generateCode(): string
    {
        return (string) random_int(1000000000000000, 9999999999999999);
    }

    /**
     * Create gift card.
     *
     * @param array $requestData
     * @return GiftCard
     */
    public function createGiftCard(array $requestData): GiftCard
    {
        $data = $requestData;
        if (!empty($data['user'])) {
            $data['customer_id'] = null;
        } else {
            $data['user_id'] = null;
        }

        $data['is_active'] = true;
        $data['created_by'] = Auth::id();
        $data['expense'] = 0;

        $giftCard = $this->giftCardRepository->create($data);

        // Optional email notification
        try {
            if ($data['user_id']) {
                $user = User::find($data['user_id']);
                if ($user && $user->email) {
                    $data['email'] = $user->email;
                    $data['name'] = $user->name;
                    Mail::send('mail.gift_card_create', $data, function ($message) use ($data) {
                        $message->to($data['email'])->subject('GiftCard');
                    });
                }
            } else {
                $customer = Customer::find($data['customer_id']);
                if ($customer && $customer->email) {
                    $data['email'] = $customer->email;
                    $data['name'] = $customer->name;
                    Mail::send('mail.gift_card_create', $data, function ($message) use ($data) {
                        $message->to($data['email'])->subject('GiftCard');
                    });
                }
            }
        } catch (\Exception $e) {
            // Email failure handled safely without interrupting transaction
        }

        return $giftCard;
    }

    /**
     * Recharge existing gift card.
     *
     * @param array $requestData
     * @return GiftCardRecharge
     */
    public function rechargeGiftCard(array $requestData): GiftCardRecharge
    {
        $giftCard = $this->giftCardRepository->findOrFail($requestData['gift_card_id']);
        $giftCard->amount += $requestData['amount'];
        $giftCard->save();

        return GiftCardRecharge::create([
            'gift_card_id' => $requestData['gift_card_id'],
            'amount'       => $requestData['amount'],
            'user_id'      => Auth::id(),
        ]);
    }

    /**
     * Update an existing gift card.
     *
     * @param int|string $id
     * @param array $requestData
     * @return GiftCard
     */
    public function updateGiftCard($id, array $requestData): GiftCard
    {
        $data = $requestData;

        if (isset($data['card_no_edit'])) {
            $data['card_no'] = $data['card_no_edit'];
        }
        if (isset($data['amount_edit'])) {
            $data['amount'] = $data['amount_edit'];
        }
        if (isset($data['expired_date_edit'])) {
            $data['expired_date'] = $data['expired_date_edit'];
        }

        if (!empty($data['user_edit']) || !empty($data['user'])) {
            $data['user_id'] = $data['user_id_edit'] ?? ($data['user_id'] ?? null);
            $data['customer_id'] = null;
        } else {
            $data['user_id'] = null;
            $data['customer_id'] = $data['customer_id_edit'] ?? ($data['customer_id'] ?? null);
        }

        $giftCard = $this->giftCardRepository->findOrFail($id);
        $giftCard->update($data);

        return $giftCard;
    }

    /**
     * Delete a gift card.
     *
     * @param int|string $id
     * @return bool
     */
    public function deleteGiftCard($id): bool
    {
        $giftCard = $this->giftCardRepository->findOrFail($id);
        $giftCard->is_active = false;

        return (bool) $giftCard->save();
    }

    /**
     * Deactivate multiple gift cards by IDs.
     *
     * @param array $ids
     * @return bool
     */
    public function deleteMultipleGiftCards(array $ids): bool
    {
        if (empty($ids)) {
            return true;
        }

        return (bool) GiftCard::whereIn('id', $ids)->update(['is_active' => false]);
    }
}
