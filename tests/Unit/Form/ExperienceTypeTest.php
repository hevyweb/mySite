<?php

namespace App\Tests\Unit\Form;

use App\Entity\Experience;
use App\Form\ExperienceType;
use App\Service\Language;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;

class ExperienceTypeTest extends AbstractFormTypeTestCase
{
    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [new ExperienceType($this->getTranslator(), new Language($this->getTranslator(), ['en', 'uk']))];
    }

    public function testSubmitValidDataMapsExperience(): void
    {
        $experience = new Experience();
        $form = $this->factory->create(ExperienceType::class, $experience);

        $form->submit($this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('Senior developer', $experience->getName());
        $this->assertSame('uk', $experience->getLocale());
        $this->assertSame('Building things', $experience->getDescription());
        $this->assertSame('2020-01-01', $experience->getFromDate()->format('Y-m-d'));
        $this->assertSame('2022-06-30', $experience->getToDate()?->format('Y-m-d'));
        $this->assertSame('ACME', $experience->getCompany());
        $this->assertSame('Kyiv', $experience->getLocation());
    }

    public function testEndDateIsOptional(): void
    {
        $experience = new Experience();
        $form = $this->factory->create(ExperienceType::class, $experience);

        $form->submit(['toDate' => ''] + $this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertNull($experience->getToDate());
    }

    public function testEndDateEqualToStartDateIsValid(): void
    {
        $form = $this->factory->create(ExperienceType::class, new Experience());

        $form->submit(['toDate' => '2020-01-01'] + $this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
    }

    public function testEndDateBeforeStartDateIsRejected(): void
    {
        $form = $this->factory->create(ExperienceType::class, new Experience());

        $form->submit(['toDate' => '2019-12-31'] + $this->validData());

        $this->assertSame(['toDate' => ['Starting date is greater then end date.']], $this->getErrorMessages($form));
    }

    public function testImageIsRequiredOnlyWhenExperienceHasNoImage(): void
    {
        $withoutImage = $this->factory->create(ExperienceType::class, new Experience());

        $experience = new Experience();
        $experience->setImage('company.png');
        $withImage = $this->factory->create(ExperienceType::class, $experience);

        $this->assertTrue($withoutImage->get('image')->getConfig()->getRequired());
        $this->assertFalse($withImage->get('image')->getConfig()->getRequired());
        $this->assertFalse($withImage->get('image')->getConfig()->getMapped());
    }

    /**
     * @param array<string, string> $data
     */
    #[DataProvider('invalidDataProvider')]
    public function testSubmitInvalidData(array $data, string $field): void
    {
        $form = $this->factory->create(ExperienceType::class, new Experience());

        $form->submit($data + $this->validData());

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, $field);
    }

    public static function invalidDataProvider(): \Generator
    {
        yield 'blank name' => [['name' => ''], 'name'];
        yield 'too short name' => [['name' => 'a'], 'name'];
        yield 'too long name' => [['name' => str_repeat('a', 256)], 'name'];
        yield 'unknown locale' => [['locale' => 'de'], 'locale'];
        yield 'blank description' => [['description' => ''], 'description'];
        yield 'invalid start date' => [['fromDate' => '2020-13-45'], 'fromDate'];
        yield 'too long company' => [['company' => str_repeat('a', 65)], 'company'];
        yield 'blank location' => [['location' => ''], 'location'];
        yield 'too long location' => [['location' => str_repeat('a', 65)], 'location'];
    }

    /**
     * @return array<string, string>
     */
    private function validData(): array
    {
        return [
            'name' => 'Senior developer',
            'locale' => 'uk',
            'description' => 'Building things',
            'fromDate' => '2020-01-01',
            'toDate' => '2022-06-30',
            'company' => 'ACME',
            'location' => 'Kyiv',
        ];
    }
}
