<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Exceptions;

/**
 * The new file can be read, but has far fewer records than the copy it would replace. Somebody has to check the source:
 * if the list did shrink, accept it with ListDownloader::$minimumRatio.
 */
final class ShrunkenListException extends ListException
{
}
