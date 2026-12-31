<?php

namespace App\Auth;

use RuntimeException;

/** AD tidak dapat dihubungi; login boleh jatuh balik ke password tempatan. */
class DirectoryUnavailable extends RuntimeException
{
}
