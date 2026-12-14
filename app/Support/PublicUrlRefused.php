<?php

namespace App\Support;

/**
 * An address the store check may not fetch (see PublicUrl). The message
 * is plain words, shown to whoever typed the address.
 */
class PublicUrlRefused extends \RuntimeException
{
}
