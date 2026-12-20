<?php

namespace App\Tests\Unit\Form;

use App\Entity\Grave;
use App\Form\GraveType;
use App\Type\Gender;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;

class GraveTypeTest extends AbstractFormTypeTestCase
{
    private const IMAGE = __DIR__.'/../../Application/Controller/Resource/test_test.jpg';

    private ?string $textFile = null;

    #[\Override]
    protected function tearDown(): void
    {
        if (null !== $this->textFile && file_exists($this->textFile)) {
            unlink($this->textFile);
        }
        parent::tearDown();
    }

    /**
     * @return array<FormTypeInterface<mixed>>
     */
    #[\Override]
    protected function getTypes(): array
    {
        return [new GraveType($this->getTranslator())];
    }

    public function testSubmitValidDataMapsGrave(): void
    {
        $grave = new Grave();
        $form = $this->factory->create(GraveType::class, $grave);

        $form->submit($this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame('Taras', $grave->getFirstName());
        $this->assertSame('Shevchenko', $grave->getLastName());
        $this->assertSame('Ivanova', $grave->getMaidenName());
        $this->assertSame(Gender::MALE, $grave->getGender());
        $this->assertSame('1814-03-09', $grave->getBirthDate()?->format('Y-m-d'));
        $this->assertSame('1861-03-10', $grave->getDeathDate()->format('Y-m-d'));
        $this->assertSame('Moryntsi', $grave->getBirthPlace());
        $this->assertSame('49.1, 31.0', $grave->getBirthPlaceCoordinates());
        $this->assertSame('Saint Petersburg', $grave->getDeathPlace());
        $this->assertSame('59.9, 30.3', $grave->getDeathPlaceCoordinates());
        $this->assertSame('Taras Hill, Kaniv', $grave->getGravePlace());
        $this->assertSame('49.7, 31.5', $grave->getGravePlaceCoordinates());
        $this->assertSame('Bury me, then rise ye up', $grave->getEpitaph());
        $this->assertSame('<p>Poet and artist.</p>', $grave->getBiography());
        $this->assertTrue($grave->isPublished());
    }

    public function testOptionalFieldsCanBeEmpty(): void
    {
        $grave = new Grave();
        $form = $this->factory->create(GraveType::class, $grave);

        $form->submit([
            'firstName' => 'Taras',
            'lastName' => 'Shevchenko',
            'gender' => (string) Gender::FEMALE,
            'deathDate' => '1861-03-10',
        ]);

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertSame(Gender::FEMALE, $grave->getGender());
        $this->assertNull($grave->getBirthDate());
        $this->assertNull($grave->getMaidenName());
        $this->assertNull($grave->getBiography());
        $this->assertFalse($grave->isPublished());
    }

    public function testExistingGraveIsPrefilled(): void
    {
        $grave = new Grave();
        $grave->setFirstName('Lesya')
            ->setLastName('Ukrainka')
            ->setGender(Gender::FEMALE)
            ->setDeathDate(new \DateTime('1913-08-01'))
            ->setIsPublished(true);

        $view = $this->factory->create(GraveType::class, $grave)->createView();

        $this->assertSame('Lesya', $view['firstName']->vars['value']);
        $this->assertSame('Ukrainka', $view['lastName']->vars['value']);
        $this->assertSame((string) Gender::FEMALE, $view['gender']->vars['value']);
        $this->assertSame('1913-08-01', $view['deathDate']->vars['value']);
        $this->assertTrue($view['isPublished']->vars['checked']);
    }

    public function testDeathDateBeforeBirthDateIsRejected(): void
    {
        $form = $this->factory->create(GraveType::class, new Grave());

        $form->submit(['birthDate' => '1861-03-11'] + $this->validData());

        $this->assertSame(
            ['deathDate' => ['Date of death cannot be earlier than the date of birth.']],
            $this->getErrorMessages($form)
        );
    }

    public function testDeathDateOnBirthDateIsValid(): void
    {
        $form = $this->factory->create(GraveType::class, new Grave());

        $form->submit(['birthDate' => '1861-03-10'] + $this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
    }

    public function testDeathDateIsNotComparedWithoutBirthDate(): void
    {
        $form = $this->factory->create(GraveType::class, new Grave());

        $form->submit(['birthDate' => ''] + $this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
    }

    public function testDateOrderErrorIsAttachedToDeathDate(): void
    {
        $form = $this->factory->create(GraveType::class, new Grave());
        $form->submit(['birthDate' => '1861-03-11'] + $this->validData());

        $this->assertFalse($form->get('deathDate')->isValid());
        $this->assertTrue($form->get('birthDate')->isValid());
    }

    /**
     * @param array<string, string> $data
     */
    #[DataProvider('invalidDataProvider')]
    public function testSubmitInvalidData(array $data, string $field): void
    {
        $form = $this->factory->create(GraveType::class, new Grave());

        $form->submit($data + $this->validData());

        $this->assertFalse($form->isValid());
        $this->assertHasErrorOn($form, $field);
    }

    public static function invalidDataProvider(): \Generator
    {
        yield 'blank first name' => [['firstName' => ''], 'firstName'];
        yield 'too short first name' => [['firstName' => 'T'], 'firstName'];
        yield 'too long first name' => [['firstName' => str_repeat('a', 256)], 'firstName'];
        yield 'blank last name' => [['lastName' => ''], 'lastName'];
        yield 'too short last name' => [['lastName' => 'S'], 'lastName'];
        yield 'too long last name' => [['lastName' => str_repeat('a', 256)], 'lastName'];
        yield 'too long maiden name' => [['maidenName' => str_repeat('a', 256)], 'maidenName'];
        yield 'blank gender' => [['gender' => ''], 'gender'];
        yield 'unknown gender' => [['gender' => '3'], 'gender'];
        yield 'invalid birth date' => [['birthDate' => '1814-13-40'], 'birthDate'];
        yield 'invalid death date' => [['deathDate' => 'yesterday'], 'deathDate'];
    }

    public function testImageIsRequiredOnlyWithoutInitialData(): void
    {
        $withoutData = $this->factory->create(GraveType::class);
        $withGrave = $this->factory->create(GraveType::class, new Grave());

        $this->assertTrue($withoutData->get('image')->getConfig()->getRequired());
        $this->assertFalse($withGrave->get('image')->getConfig()->getRequired());
        $this->assertFalse($withGrave->get('image')->getConfig()->getMapped());
    }

    public function testImageUploadIsAcceptedAndNotMapped(): void
    {
        $grave = new Grave();
        $form = $this->factory->create(GraveType::class, $grave);

        $form->submit(['image' => new UploadedFile(self::IMAGE, 'grave.jpg', 'image/jpeg', null, true)] + $this->validData());

        $this->assertTrue($form->isValid(), json_encode($this->getErrorMessages($form)) ?: '');
        $this->assertInstanceOf(UploadedFile::class, $form->get('image')->getData());
    }

    public function testNonImageUploadIsRejected(): void
    {
        $this->textFile = (string) tempnam(sys_get_temp_dir(), 'grave_');
        file_put_contents($this->textFile, 'not an image');
        $form = $this->factory->create(GraveType::class, new Grave());

        $form->submit(['image' => new UploadedFile($this->textFile, 'grave.jpg', 'image/jpeg', null, true)] + $this->validData());

        $this->assertSame(
            ['image' => ['Please upload valid image. Supported formats: jpg, jpeg, png']],
            $this->getErrorMessages($form)
        );
    }

    public function testGenderChoices(): void
    {
        $view = $this->factory->create(GraveType::class, new Grave())->createView();

        $choices = array_map(fn ($choice) => [$choice->label, $choice->value], $view['gender']->vars['choices']);
        $this->assertSame([['Male', (string) Gender::MALE], ['Female', (string) Gender::FEMALE]], array_values($choices));
    }

    public function testDateFieldsUseHtml5DateInputs(): void
    {
        $form = $this->factory->create(GraveType::class, new Grave());

        foreach (['birthDate', 'deathDate'] as $field) {
            $config = $form->get($field)->getConfig();
            $this->assertTrue($config->getOption('html5'), $field);
            $this->assertSame('single_text', $config->getOption('widget'), $field);
        }
        $this->assertFalse($form->get('birthDate')->getConfig()->getRequired());
        $this->assertTrue($form->get('deathDate')->getConfig()->getRequired());
    }

    public function testConfigureOptionsSetsDataClass(): void
    {
        $resolver = new OptionsResolver();
        (new GraveType($this->getTranslator()))->configureOptions($resolver);

        $this->assertSame(['data_class' => Grave::class], $resolver->resolve());
    }

    /**
     * @return array<string, string>
     */
    private function validData(): array
    {
        return [
            'firstName' => 'Taras',
            'lastName' => 'Shevchenko',
            'maidenName' => 'Ivanova',
            'gender' => (string) Gender::MALE,
            'birthDate' => '1814-03-09',
            'deathDate' => '1861-03-10',
            'birthPlace' => 'Moryntsi',
            'birthPlaceCoordinates' => '49.1, 31.0',
            'deathPlace' => 'Saint Petersburg',
            'deathPlaceCoordinates' => '59.9, 30.3',
            'gravePlace' => 'Taras Hill, Kaniv',
            'gravePlaceCoordinates' => '49.7, 31.5',
            'epitaph' => 'Bury me, then rise ye up',
            'biography' => '<p>Poet and artist.</p>',
            'isPublished' => '1',
        ];
    }
}
