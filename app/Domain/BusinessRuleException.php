<?php

declare(strict_types=1);

namespace App\Domain;

use DomainException;

/**
 * Regra que a pessoa pode entender e resolver: a mensagem vai para a tela.
 */
final class BusinessRuleException extends DomainException {}
