<?php

namespace App\Http\Controllers\Api\Card;

use App\Http\Controllers\Controller;
use App\Http\Requests\Card\TryInstallmentRequest;
use App\Http\Resources\Card\InstallmentTrialResource;
use App\Models\Account;
use App\Services\Cards\InstallmentTrial;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class InstallmentTrialController extends Controller
{
    /**
     * "Almadan önce dene" (ADR 0042): taksitli alışverişin aylara yükü, limite ve
     * bakiyeye etkisi, taksit seçenekleri ve vade farkı. Hiçbir şey kaydetmez.
     */
    public function __invoke(TryInstallmentRequest $request, InstallmentTrial $trial): JsonResponse
    {
        $input = $request->trial();
        $card = Account::where('user_id', $request->user()->id)->findOrFail($input['account_id']);

        return response()->json(['data' => new InstallmentTrialResource(
            $trial->run($card, $input['total'], $input['count'], CarbonImmutable::parse($input['date']), $input['cash'], BusinessDate::today()),
        )]);
    }
}
