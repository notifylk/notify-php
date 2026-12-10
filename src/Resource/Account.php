<?php

declare(strict_types=1);

namespace Notify\Resource;

use Notify\Exception\ApiException;
use Notify\Model\Account as AccountModel;

/**
 * The account behind the API token: `$client->account`.
 */
final class Account extends AbstractResource
{
    /**
     * Gets the account and its balance (`GET /account`, operation `getAccount`).
     *
     *     $balance = $client->account->get()->balance()?->amount(); // "1200.50"
     *
     * @throws ApiException on an error response, or ApiConnectionException when no response arrived
     */
    public function get(): AccountModel
    {
        $response = $this->transport->request('GET', '/account');

        return AccountModel::fromArray(self::data($response), $response->requestId());
    }
}
