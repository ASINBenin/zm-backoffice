<?php declare(strict_types=1);

namespace Monarc\BackOffice\Validator\InputValidator\Campaign;

use DateTimeInterface;
use Laminas\Filter\ToInt;
use Laminas\Validator\Date;
use Laminas\Validator\GreaterThan;
use Monarc\Core\Validator\InputValidator\AbstractInputValidator;

/**
 * Avancement de l'analyse d'une campagne, remonté par le FO de l'entité.
 */
class PostCampaignProgressInputValidator extends AbstractInputValidator
{
    protected function getRules(): array
    {
        return [
            self::getCountRule('risksCount'),
            self::getCountRule('evaluatedRisksCount'),
            self::getDateTimeRule('analysisCreatedAt', true),
            self::getDateTimeRule('lastActivityAt', false),
        ];
    }

    private static function getCountRule(string $name): array
    {
        return [
            'name' => $name,
            'required' => true,
            'allow_empty' => true,
            'filters' => [['name' => ToInt::class]],
            'validators' => [['name' => GreaterThan::class, 'options' => ['min' => 0, 'inclusive' => true]]],
        ];
    }

    private static function getDateTimeRule(string $name, bool $isRequired): array
    {
        return [
            'name' => $name,
            'required' => $isRequired,
            'allow_empty' => !$isRequired,
            'validators' => [['name' => Date::class, 'options' => ['format' => DateTimeInterface::ATOM]]],
        ];
    }
}
