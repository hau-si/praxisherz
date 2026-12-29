<?php
declare(strict_types=1);
namespace PraxisherzDoku;

/** Gespeichert werden sollte ein Text, dessen Grundlage inzwischen jemand anders geändert hat (HTTP 409). */
final class Konflikt extends \InvalidArgumentException {}
