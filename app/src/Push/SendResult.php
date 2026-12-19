<?php

namespace App\Push;

enum SendResult
{
    case Sent;
    /** Jeton périmé (app désinstallée, autorisation retirée) : l'appareil est à oublier. */
    case InvalidToken;
    case Failed;
}
