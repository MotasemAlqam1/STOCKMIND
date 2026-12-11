<?php

namespace App\Services\AI;

use App\Enums\AiIntent;

class AiAnswer
{
    public static function render(AiIntent $intent, string $locale, array $facts, string $outcome): string
    {
        $ar = $locale === 'ar';
        if ($outcome === 'insufficient_data') {
            return $ar ? 'لا تتوفر بيانات كافية للإجابة عن هذا الطلب.' : 'There is not enough available data to answer this request.';
        }

        return match ($intent) {
            AiIntent::Stock => sprintf($ar ? 'المخزون المتاح في المستودع المحدد: %s وحدة.' : 'Stock on hand in the selected warehouse: %s units.',
                $facts['on_hand']),
            AiIntent::PurchaseOrder => sprintf($ar ? 'الكمية المطلوبة %s وحدة، والمقبولة %s وحدة، والمتبقية %s وحدة.'
                : 'Ordered: %s units. Accepted: %s units. Outstanding: %s units.',
                $facts['ordered'], $facts['accepted'], $facts['outstanding']),
            AiIntent::Demand => sprintf($ar ? 'الطلب الملبّى: %s وحدة خلال %s يومًا مؤهلًا، منها %s يومًا دون طلب.'
                : 'Fulfilled demand: %s units across %s eligible days, including %s days with zero demand.',
                $facts['units'], $facts['eligible_days'], $facts['zero_demand_days']),
            AiIntent::Forecast => sprintf($ar ? 'إجمالي الطلب المتوقع: %s وحدة خلال %s يومًا، بناءً على الطلب الملبّى.'
                : 'Forecast demand: %s units over %s days, based on fulfilled demand.',
                $facts['forecast_total'], $facts['horizon_days']),
            AiIntent::Recommendation => sprintf($ar ? 'المخزون الحالي: %s وحدة. التوريد المعلّق: %s وحدة. عدد مقترحات الموردين المعروضة: %s.'
                : 'On hand: %s units. Outstanding supply: %s units. Supplier proposals shown: %s.',
                $facts['units_on_hand'], $facts['outstanding_total'], count($facts['proposals'])),
        };
    }

    public static function limitations(AiIntent $intent, string $locale, string $outcome): array
    {
        $ar = $locale === 'ar';
        $result = [];
        if ($intent->needsForecasting()) {
            $result[] = $ar ? 'تغطي البيانات الطلب الملبّى فقط؛ لا تقيس الطلب المفقود.'
                : 'The data covers fulfilled demand only. Lost demand is unknown.';
        }
        if ($intent === AiIntent::Recommendation) {
            $result[] = $ar ? 'التوريد المعلّق غير متاح في المخزون الحالي.' : 'Outstanding supply is separate from stock on hand.';
        }
        if ($outcome === 'facts_only') {
            $result[] = $ar ? 'عُرضت الحقائق المتحققة مباشرة.' : 'Verified facts are shown directly.';
        }

        return $result;
    }
}
