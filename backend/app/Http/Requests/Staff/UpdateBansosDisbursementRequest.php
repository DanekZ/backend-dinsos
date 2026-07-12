<?php

namespace App\Http\Requests\Staff;

use App\Enums\DisbursementStatus;
use App\Models\BansosDisbursement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class UpdateBansosDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $max = (int) config('dinsos.disbursement_max_nominal');
        $nominal = ['sometimes', 'integer', 'min:1'];
        if ($max > 0) {
            $nominal[] = 'max:'.$max;
        }

        return [
            'program_id' => ['sometimes', 'integer', Rule::exists('bansos_programs', 'id')],
            'individual_id' => ['sometimes', 'nullable', 'integer', Rule::exists('individuals', 'id')],
            'household_id' => ['sometimes', 'nullable', 'integer', Rule::exists('households', 'id')],
            'periode' => ['sometimes', 'string', 'max:20'],
            'nominal' => $nominal,
            'status' => ['sometimes', new Enum(DisbursementStatus::class)],
            'tanggal_salur' => ['sometimes', 'nullable', 'date'],
            'metode' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }

    /**
     * Add an after-hook that ensures ≥1 of individual_id/household_id remains non-null
     * after applying the requested changes to the current persisted model values.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            /** @var BansosDisbursement $disbursement */
            $disbursement = $this->route('disbursement');
            [$individualId, $householdId] = $this->effectiveRecipientIds($disbursement);

            if ($individualId === null && $householdId === null) {
                $this->addRecipientError($v);
            }
        });
    }

    /**
     * @return array{0: mixed, 1: mixed}
     */
    private function effectiveRecipientIds(BansosDisbursement $disbursement): array
    {
        return [
            $this->has('individual_id') ? $this->input('individual_id') : $disbursement->individual_id,
            $this->has('household_id') ? $this->input('household_id') : $disbursement->household_id,
        ];
    }

    private function addRecipientError(Validator $validator): void
    {
        $validator->errors()->add(
            'individual_id',
            'Minimal satu dari penerima individu atau keluarga harus diisi.'
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'program_id.exists' => 'Program bansos tidak ditemukan.',
            'individual_id.exists' => 'Data individu penerima tidak ditemukan.',
            'household_id.exists' => 'Data keluarga penerima tidak ditemukan.',
            'nominal.integer' => 'Nominal penyaluran harus berupa angka.',
            'nominal.min' => 'Nominal penyaluran tidak boleh kurang dari nol.',
            'status.Illuminate\\Validation\\Rules\\Enum' => 'Status penyaluran tidak valid.',
            'tanggal_salur.date' => 'Tanggal salur harus berupa tanggal yang valid.',
        ];
    }
}
