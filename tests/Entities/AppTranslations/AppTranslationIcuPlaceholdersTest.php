<?php

declare(strict_types=1);

namespace DDD\Tests\Translations\Entities\AppTranslations;

use DDD\Domain\Common\Entities\AppTranslations\AppTranslationKey;
use DDD\Domain\Common\Entities\AppTranslations\Maintenance\AppTranslationPlaceholders;
use DDD\Domain\Common\Services\AppTranslations\AppTranslationsMaintenanceService;
use PHPUnit\Framework\TestCase;

/** UI texts are read as ICU messages: branch words are text, the arguments, `#` and `%name%` are placeholders */
class AppTranslationIcuPlaceholdersTest extends TestCase
{
    protected function findPlaceholderProblem(string $referenceText, string $text): ?string
    {
        $appTranslationKey = new AppTranslationKey();
        $appTranslationKey->key = $referenceText;
        return (new AppTranslationsMaintenanceService())->findPlaceholderProblem($appTranslationKey, $referenceText, $text, 'fr');
    }

    /**
     * @return array<string, string[]>
     */
    public static function provideTranslationsThatKeepThePlaceholders(): array
    {
        return [
            'plural' => ['{count, plural, one {column} other {columns}}', '{count, plural, one {colonne} other {colonnes}}'],
            'plural with #' => ['{count, plural, one {# column} other {# columns}}', '{count, plural, one {# colonne} other {# colonnes}}'],
            'exact branch' => [
                '{count, plural, one {answered} =2 {both answered} other {# answered}}',
                '{count, plural, one {a répondu} =2 {les deux ont répondu} other {# ont répondu}}',
            ],
            'select' => ['{gender, select, female {her rides} male {his rides} other {their rides}}', '{gender, select, female {ses trajets} male {ses trajets} other {leurs trajets}}'],
            'selectordinal' => ['{place, selectordinal, one {#st} two {#nd} few {#rd} other {#th}}', '{place, selectordinal, one {#er} other {#e}}'],
            'nested argument and percent placeholder' => [
                '{count, plural, one {{name} booked # table at %venue%} other {{name} booked # tables at %venue%}}',
                '{count, plural, one {{name} a réservé # table chez %venue%} other {{name} a réservé # tables chez %venue%}}',
            ],
            'nested select in plural' => [
                '{count, plural, offset:1 =0 {nobody} other {{gender, select, female {she and # others} other {he and # others}}}}',
                '{count, plural, offset:1 =0 {personne} other {{gender, select, female {elle et # autres} other {lui et # autres}}}}',
            ],
            'more plural categories' => ['{count, plural, one {# ride} other {# rides}}', '{count, plural, one {# jazda} few {# jazdy} many {# jazd} other {# jazdy}}'],
            'number argument' => ['Total: {amount, number, ::currency/EUR}', 'Total : {amount, number, ::currency/EUR}'],
            'quoted braces and apostrophes' => ["Write '{'name'}' for {name}", "Écrivez '{'name'}' pour {name}, l''utilisateur"],
            'french apostrophe' => ['Welcome {name}', "Bienvenue chez l'équipe, {name}"],
        ];
    }

    /** @dataProvider provideTranslationsThatKeepThePlaceholders */
    public function testBranchWordsAreNoPlaceholders(string $referenceText, string $text): void
    {
        self::assertNull($this->findPlaceholderProblem($referenceText, $text));
    }

    public function testTheArgumentsAndTheNumberSignAreThePlaceholders(): void
    {
        self::assertSame(
            ['%venue%', '{count}', '{name}', '#'],
            AppTranslationPlaceholders::fromText('{count, plural, one {{name} booked # table at %venue%} other {{name} booked # tables at %venue%}}')->placeholders
        );
        self::assertSame(['{gender}'], AppTranslationPlaceholders::fromText('{gender, select, male {# rides} other {rides}}')->placeholders);
        self::assertSame(['{count}'], AppTranslationsMaintenanceService::extractPlaceholders('{count, plural, one {column} other {columns}}'));
    }

    public function testADroppedPercentPlaceholderIsFound(): void
    {
        $placeholderProblem = $this->findPlaceholderProblem('Your table at %venue% is ready', 'Votre table est prête');
        self::assertStringContainsString('leaves out the placeholder %venue%', (string)$placeholderProblem);
    }

    public function testARenamedPlaceholderIsFound(): void
    {
        $placeholderProblem = $this->findPlaceholderProblem('Zone %zone% is closed', 'La zone %zoneName% est fermée');
        self::assertStringContainsString('%zone%', (string)$placeholderProblem);
    }

    public function testPlaceholdersDroppedInsideBranchesAreFound(): void
    {
        self::assertStringContainsString('%venue%', (string)$this->findPlaceholderProblem(
            '{count, plural, one {# table at %venue%} other {# tables at %venue%}}',
            '{count, plural, one {# table} other {# tables}}'
        ));
        self::assertStringContainsString('{name}', (string)$this->findPlaceholderProblem(
            '{count, plural, one {{name} booked} other {{name} booked}}',
            '{count, plural, one {a réservé} other {ont réservé}}'
        ));
        self::assertStringContainsString('placeholder #', (string)$this->findPlaceholderProblem(
            '{count, plural, one {# table} other {# tables}}',
            '{count, plural, one {une table} other {des tables}}'
        ));
        self::assertStringContainsString('{count}', (string)$this->findPlaceholderProblem(
            '{count, plural, one {# table} other {# tables}}',
            '{nombre, plural, one {# table} other {# tables}}'
        ));
    }

    /**
     * @return array<string, string[]>
     */
    public static function provideMalformedTranslations(): array
    {
        return [
            'branch never closed' => ['{count, plural, one {colonne other {colonnes}}', 'never closed'],
            'block never closed' => ['{count, plural, one {colonne} other {colonnes}', 'never closed'],
            'stray closing brace' => ['{count, plural, one {colonne} other {colonnes}}}', 'closes no `{`'],
            'branch without text' => ['{count, plural, one colonne other {colonnes}}', 'has no `{…}` text'],
            'brace without argument' => ['{count, plural, one {colonne} other {colonnes}} { }', 'no argument name'],
            'block without branches' => ['{count, plural,}', 'has no branches'],
        ];
    }

    /** @dataProvider provideMalformedTranslations */
    public function testMalformedTranslationsAreRefusedWithAReason(string $text, string $expectedReason): void
    {
        $placeholderProblem = (string)$this->findPlaceholderProblem('{count, plural, one {column} other {columns}}', $text);
        self::assertStringContainsString('no valid ICU message', $placeholderProblem);
        self::assertStringContainsString($expectedReason, $placeholderProblem);
        self::assertFalse(AppTranslationPlaceholders::fromText($text)->isValidMessage());
    }

    public function testAReferenceTextThatIsNoIcuMessageKeepsThePatternReading(): void
    {
        $referenceText = 'Use {name} in a {block';
        self::assertFalse(AppTranslationPlaceholders::fromText($referenceText)->isValidMessage());
        self::assertSame(['{name}'], AppTranslationsMaintenanceService::extractPlaceholders($referenceText));
        self::assertNull($this->findPlaceholderProblem($referenceText, 'Utilisez {name} dans un {bloc'));
        self::assertStringContainsString('{name}', (string)$this->findPlaceholderProblem($referenceText, 'Utilisez le nom'));
    }

    public function testDeepNestingIsRefusedWithoutCrashing(): void
    {
        $text = str_repeat('{count, plural, other {', 200) . 'x' . str_repeat('}}', 200);
        $appTranslationPlaceholders = AppTranslationPlaceholders::fromText($text);
        self::assertStringContainsString('nests deeper', (string)$appTranslationPlaceholders->syntaxProblem);
    }
}
