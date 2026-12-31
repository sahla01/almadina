<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'code'               => $this->code,
            'name'               => $this->name,
            'shop_name'          => $this->shop_name,
            'contact_person'     => $this->contact_person,
            'phone'              => $this->phone,
            'alternate_phone'    => $this->alternate_phone,
            'email'              => $this->email,
            'address'            => $this->address,
            'latitude'           => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude'          => $this->longitude !== null ? (float) $this->longitude : null,
            'status'             => $this->status,
            'notes'              => $this->notes,

            'country'   => $this->whenLoaded('country', fn () => $this->country !== null ? [
                'id'   => $this->country->id,
                'name' => $this->country->name,
            ] : null),

            'branch'    => $this->whenLoaded('branch', fn () => $this->branch !== null ? [
                'id'   => $this->branch->id,
                'name' => $this->branch->name,
            ] : null),

            'route'     => $this->whenLoaded('route', fn () => $this->route !== null ? [
                'id'   => $this->route->id,
                'name' => $this->route->name,
            ] : null),

            'customer_group' => $this->whenLoaded('customerGroup', fn () => $this->customerGroup !== null ? [
                'id'   => $this->customerGroup->id,
                'name' => $this->customerGroup->name,
            ] : null),

            'salesman'  => $this->whenLoaded('salesman', fn () => $this->salesman !== null ? [
                'id'   => $this->salesman->id,
                'name' => $this->salesman->name,
            ] : null),
        ];
    }
}
