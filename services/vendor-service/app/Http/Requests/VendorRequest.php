<?php

namespace App\Http\Requests;

use App\Support\VendorRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Full application. Also used for resubmitting a rejected or pending application.
 */
class VendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $country = $this->input('country');
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'business_name' => [$required, 'string', 'max:120'],
            'business_type' => [$required, Rule::in(['individual', 'company'])],
            'country' => [$required, Rule::in(VendorRules::COUNTRIES)],
            'email' => [$required, 'email', 'max:255'],
            'phone' => [$required, 'string', 'regex:/^\+\d{10,15}$/'],
            'address' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'kyc_id_type' => [$required, Rule::in(VendorRules::kycTypes($country ?? $this->vendorCountry()))],
            'kyc_id_number' => [$required, 'string', function ($attribute, $value, $fail) use ($country) {
                $pattern = VendorRules::kycPattern($country ?? $this->vendorCountry(), $this->input('kyc_id_type'));
                if ($pattern && ! preg_match($pattern, (string) $value)) {
                    $fail('The ID number is not in the right format for this ID type.');
                }
            }],
            'payout_method' => [$required, Rule::in(VendorRules::PAYOUT_METHODS[$country ?? $this->vendorCountry()] ?? [])],
            'payout_bank_code' => ['required_if:payout_method,bank', 'nullable', 'string', 'max:20'],
            'payout_bank_name' => ['nullable', 'string', 'max:120'],
            'payout_account_number' => [$required, 'string', 'regex:/^\d{6,20}$/'],
            'payout_account_name' => [$required, 'string', 'max:120'],
            'payout_provider' => ['required_if:payout_method,mobile_money', 'nullable',
                Rule::in(VendorRules::MOBILE_MONEY_PROVIDERS[$country ?? $this->vendorCountry()] ?? [])],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Use the international format, for example +2348012345678.',
            'payout_account_number.regex' => 'The account or wallet number should be 6 to 20 digits.',
        ];
    }

    private function vendorCountry(): ?string
    {
        return \App\Models\Vendor::where('owner_user_id', $this->user()?->id)->value('country');
    }
}
