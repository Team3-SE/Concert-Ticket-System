<?php

/**
 * StoreConcertZoneRulesTest
 * ทดสอบการตรวจราคา ความจุ และชื่อโซนใน StoreConcertRequest
 * Author : Team 3
 * Created : 31/12/2569
 * Updated : 31/12/2569 Team 3
 */

namespace Tests\Unit\Requests;

use App\Http\Requests\Organizer\StoreConcertRequest;
use App\Models\Zone;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

class StoreConcertZoneRulesTest extends TestCase
{
    private const PRICE_ERROR = 'โซน GA: กรุณาระบุราคาตั๋วที่ถูกต้อง';
    private const CAPACITY_ERROR = 'โซน GA: ความจุโซนยืนต้องเป็นจำนวนเต็มระหว่าง 1 ถึง 100,000 คน';

    /**
     * test_zone_price_boundaries($price, $error)
     * UT-ZONE-005 ถึง UT-ZONE-010: ราคาโซน 0 ถึง 9,999,999.99
     *
     * @param float $price ราคาโซน
     * @param string|null $error ข้อความผิดพลาดที่คาดหวัง (null = ผ่าน)
     * @return void ไม่มีค่าส่งกลับ
     */
    #[DataProvider('prices')]
    public function test_zone_price_boundaries(float $price, ?string $error): void
    {
        [$message, $zones] = $this->validateZones([$this->standing(['price' => $price])]);
        $this->assertSame($error, $message);
        $this->assertSame($error === null ? [$price] : [], array_column($zones, 'price'));
    }

    /**
     * prices()
     * ชุดข้อมูลทดสอบ (ชื่อชุดขึ้นต้นด้วยรหัสเทสเคส)
     *
     * @return array ชุดข้อมูล
     */
    public static function prices(): array
    {
        return [
            'UT-ZONE-005 -0.01'       => [-0.01, self::PRICE_ERROR],
            'UT-ZONE-006 0'           => [0.0, null],
            'UT-ZONE-007 0.01'        => [0.01, null],
            'UT-ZONE-008 9999999.98'  => [9999999.98, null],
            'UT-ZONE-009 9999999.99'  => [9999999.99, null],
            'UT-ZONE-010 10000000.00' => [10000000.0, self::PRICE_ERROR],
        ];
    }

    /**
     * test_standing_capacity_boundaries($capacity, $error)
     * UT-ZONE-011 ถึง UT-ZONE-016: ความจุโซนยืน 1 ถึง 100,000
     *
     * @param int $capacity ความจุโซน
     * @param string|null $error ข้อความผิดพลาดที่คาดหวัง (null = ผ่าน)
     * @return void ไม่มีค่าส่งกลับ
     */
    #[DataProvider('capacities')]
    public function test_standing_capacity_boundaries(int $capacity, ?string $error): void
    {
        [$message, $zones] = $this->validateZones([$this->standing(['capacity' => $capacity])]);
        $this->assertSame($error, $message);
        $this->assertSame($error === null ? [$capacity] : [], array_column($zones, 'capacity'));
    }

    /**
     * capacities()
     * ชุดข้อมูลทดสอบ (ชื่อชุดขึ้นต้นด้วยรหัสเทสเคส)
     *
     * @return array ชุดข้อมูล
     */
    public static function capacities(): array
    {
        return [
            'UT-ZONE-011 0'      => [0, self::CAPACITY_ERROR],
            'UT-ZONE-012 1'      => [1, null],
            'UT-ZONE-013 2'      => [2, null],
            'UT-ZONE-014 99999'  => [99999, null],
            'UT-ZONE-015 100000' => [100000, null],
            'UT-ZONE-016 100001' => [100001, self::CAPACITY_ERROR],
        ];
    }

    /**
     * test_duplicate_zone_name_is_rejected_case_insensitively()
     * UT-ZONE-017: ชื่อโซนที่ซ้ำกันโดยต่างแค่ตัวพิมพ์เล็กใหญ่หรือช่องว่างหัวท้ายถูกปฏิเสธ
     *
     * @return void ไม่มีค่าส่งกลับ
     */
    public function test_duplicate_zone_name_is_rejected_case_insensitively(): void
    {
        [$message, $zones] = $this->validateZones([$this->standing(['name' => 'VIP']), $this->standing(['name' => ' vip '])]);
        $this->assertSame('ชื่อโซน "vip" ซ้ำกัน กรุณาใช้ชื่อโซนที่ไม่ซ้ำกัน', $message);
        $this->assertSame([], $zones);
    }

    /**
     * standing($override)
     * ข้อมูลโซนยืนตั้งต้น
     *
     * @param array $override ค่าที่ต้องการเปลี่ยน
     * @return array ผลลัพธ์ที่ใช้ตรวจ
     */
    private function standing(array $override): array
    {
        return array_merge(['name' => 'GA', 'zone_type' => Zone::TYPE_STANDING, 'price' => 1000, 'capacity' => 100], $override);
    }

    /**
     * validateZones($zones)
     * ตรวจรายการโซนแล้วคืนข้อความผิดพลาดกับโซนที่ผ่าน
     *
     * @param array $zones รายการโซน
     * @return array ผลลัพธ์ที่ใช้ตรวจ
     */
    private function validateZones(array $zones): array
    {
        $request = StoreConcertRequest::create('/', 'POST', ['zones_json' => json_encode($zones)]);
        $validator = Validator::make([], []);
        (new ReflectionMethod($request, 'validateZoneList'))->invoke($request, $validator);

        return [$validator->errors()->first('zones') ?: null, $request->getValidatedZones()];
    }
}
