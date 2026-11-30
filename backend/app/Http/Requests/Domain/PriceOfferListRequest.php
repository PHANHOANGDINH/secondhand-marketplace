<?php

namespace App\Http\Requests\Domain;

/** Negotiation lists: `open=1` keeps only the live ones. */
class PriceOfferListRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['open' => ['nullable', 'boolean']];
    }
}
