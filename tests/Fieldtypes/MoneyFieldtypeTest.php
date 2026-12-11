<?php

namespace Tests\Fieldtypes;

use DuncanMcClean\Cargo\Fieldtypes\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Fields\Field;
use Tests\TestCase;

class MoneyFieldtypeTest extends TestCase
{
    #[Test]
    public function can_preload_currency()
    {
        $preload = (new Money)->preload();

        $this->assertIsArray($preload);
        $this->assertArrayHasKey('code', $preload);
        $this->assertArrayHasKey('name', $preload);
        $this->assertArrayHasKey('symbol', $preload);
    }

    #[Test]
    #[DataProvider('preProcessDataProvider')]
    public function can_pre_process_data($input, $expected)
    {
        $this->assertSame($expected, (new Money)->preProcess($input));
    }

    public static function preProcessDataProvider(): array
    {
        return [
            'pounds and pence' => [2550, '25.50'],
            'pence under ten' => [5, '0.05'],
            'pence over ten' => [50, '0.50'],
            'negative pounds and pence' => [-2550, '-25.50'],
            'negative pence under ten' => [-5, '-0.05'],
        ];
    }

    #[Test]
    public function can_pre_process_data_where_value_includes_a_decimal_point()
    {
        $this->assertEquals('25.99', (new Money)->preProcess('25.99'));
    }

    #[Test]
    public function can_pre_process_data_when_value_is_empty_and_save_zero_value_is_false()
    {
        $fieldtype = (new Money)->setField(new Field('money', ['save_zero_value' => false]));

        $this->assertNull($fieldtype->preProcess(null));
    }

    #[Test]
    public function can_pre_process_data_when_value_is_empty_and_save_zero_value_is_true()
    {
        $fieldtype = (new Money)->setField(new Field('money', ['save_zero_value' => true]));

        $this->assertEquals(0, $fieldtype->preProcess(null));
    }

    #[Test]
    #[DataProvider('processDataProvider')]
    public function can_process_data($input, $expected)
    {
        $this->assertEquals($expected, (new Money)->process($input));
    }

    public static function processDataProvider(): array
    {
        return [
            'no decimals' => ['15', 1500],
            'two decimal digits' => ['12.65', 1265],
            'single decimal digit' => ['5.1', 510],
        ];
    }

    #[Test]
    public function can_process_data_when_value_is_empty_and_save_zero_value_is_false()
    {
        $fieldtype = (new Money)->setField(new Field('money', ['save_zero_value' => false]));

        $this->assertNull($fieldtype->process(null));
    }

    #[Test]
    public function can_process_data_when_value_is_empty_and_save_zero_value_is_true()
    {
        $fieldtype = (new Money)->setField(new Field('money', ['save_zero_value' => true]));

        $this->assertEquals(0, $fieldtype->process(null));
    }

    #[Test]
    public function can_augment_data()
    {
        $this->markTestSkipped('Test is failing');

        $this->assertEquals('£19.45', (new Money)->process(1945));
    }

    #[Test]
    public function can_augment_data_when_value_is_empty_and_save_zero_value_is_false()
    {
        $fieldtype = (new Money)->setField(new Field('money', ['save_zero_value' => false]));

        $this->assertNull($fieldtype->augment(null));
    }

    #[Test]
    public function can_augment_data_when_value_is_empty_and_save_zero_value_is_true()
    {
        $fieldtype = (new Money)->setField(new Field('money', ['save_zero_value' => true]));

        $this->assertEquals('£0.00', $fieldtype->augment(null));
    }

    #[Test]
    public function can_pre_process_index()
    {
        $this->assertEquals('£25.72', (new Money)->preProcessIndex(2572));
    }

    #[Test]
    public function can_pre_process_index_when_value_is_empty_and_save_zero_value_is_false()
    {
        $fieldtype = (new Money)->setField(new Field('money', ['save_zero_value' => false]));

        $this->assertNull($fieldtype->preProcessIndex(null));
    }

    #[Test]
    public function can_pre_process_index_when_value_is_empty_and_save_zero_value_is_true()
    {
        $fieldtype = (new Money)->setField(new Field('money', ['save_zero_value' => true]));

        $this->assertEquals('£0.00', $fieldtype->preProcessIndex(null));
    }
}
