<?php
declare(strict_types=1);

namespace Irios\Media\Api;

/**
 * What the IRIOS Media sync service needs to receive and check the module's stock notices (REST, resource
 * Irios_Media::feed), scoped to the store view of the URL (/rest/<store code>/V1/irios-media/v1/sync).
 */
interface SyncInterface
{
    /**
     * Where the stock notices of this store view go and the secret they are signed with, wrapped in a one-element
     * list: [{webhook_url, webhook_secret}]. Both null when IRIOS Media is not set up on the store view.
     *
     * @return mixed
     */
    public function sync();
}
