<?php

namespace App\Support;

/**
 * Server-side checks for the numeric fields of listing forms (admin + vendor), so text like
 * "two" or "sdfghjkl" can't be saved as a price, bed count or discount even when the form's
 * own checks are bypassed.
 */
class ListingNumericRules
{
    public static function rules(string $module): array
    {
        $money = 'nullable|numeric|min:0';
        $count = 'nullable|integer|min:0';

        $rules = match ($module) {
            'space' => [
                'price'                  => $money,
                'sale_price'             => $money,
                'max_guests'             => $count,
                'bed'                    => $count,
                'bathroom'               => $count,
                'square'                 => $count,
                'min_day_before_booking' => $count,
                'min_day_stays'          => $count,
                'discount_by_days'          => 'nullable|array',
                'discount_by_days.*.from'   => 'nullable|integer|min:0',
                'discount_by_days.*.to'     => 'nullable|integer|min:0|gte:discount_by_days.*.from',
                'discount_by_days.*.amount' => 'nullable|numeric|min:0',
            ],
            'car' => [
                'price'                  => $money,
                'sale_price'             => $money,
                'passenger'              => $count,
                'baggage'                => $count,
                'door'                   => $count,
                'number'                 => $count,
                'min_day_before_booking' => $count,
                'min_day_stays'          => $count,
            ],
            'boat' => [
                'price_per_hour'         => $money,
                'price_per_day'          => $money,
                'max_guest'              => $count,
                'cabin'                  => $count,
                'number'                 => $count,
                'min_day_before_booking' => $count,
            ],
            default => [],
        };

        return $rules;
    }

    public static function messages(): array
    {
        return [
            '*.numeric'  => __('The :attribute must be a number.'),
            '*.integer'  => __('The :attribute must be a whole number.'),
            '*.min'      => __('The :attribute can not be negative.'),
            'discount_by_days.*.to.gte' => __('Discount "To" days must be greater than or equal to "From".'),
        ];
    }

    public static function attributes(): array
    {
        return [
            'price' => __('price'),
            'sale_price' => __('sale price'),
            'max_guests' => __('max guests'),
            'max_guest' => __('max guests'),
            'bed' => __('number of beds'),
            'bathroom' => __('number of bathrooms'),
            'square' => __('square'),
            'min_day_before_booking' => __('minimum advance reservations'),
            'min_day_stays' => __('minimum day stay'),
            'discount_by_days.*.from' => __('discount "From" days'),
            'discount_by_days.*.to' => __('discount "To" days'),
            'discount_by_days.*.amount' => __('discount amount'),
            'passenger' => __('passenger'),
            'baggage' => __('baggage'),
            'door' => __('door'),
            'cabin' => __('cabin'),
            'price_per_hour' => __('price per hour'),
            'price_per_day' => __('price per day'),
        ];
    }

    /** Validate the request; throws a ValidationException (422 JSON for API calls). */
    public static function validate(\Illuminate\Http\Request $request, string $module): void
    {
        $rules = static::rules($module);
        if (!$rules) {
            return;
        }
        $request->validate($rules, static::messages(), static::attributes());
    }
}
