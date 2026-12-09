<?php

/**
 * StoreConcertRequest
 * ตรวจสอบความถูกต้องของข้อมูลฟอร์มสร้างคอนเสิร์ต 3 ขั้นตอนฝั่ง Organizer
 * Author : 67160308 สิรวิชญ์ สุภาผล
 * Created : 07/12/2569
 * Updated : 07/12/2569 67160308 สิรวิชญ์ สุภาผล
 */

namespace App\Http\Requests\Organizer;

use App\Models\Concert;
use App\Models\Seat;
use App\Models\Zone;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreConcertRequest extends FormRequest
{
    /**
     * ความยาวสูงสุดของข้อความทั่วไปและคำอธิบายคอนเสิร์ต
     */
    private const MAX_TEXT_LENGTH = 255;

    private const MAX_VENUE_LENGTH = 500;

    private const MAX_PHONE_LENGTH = 50;

    private const MAX_DESCRIPTION_LENGTH = 10000;

    /**
     * ขีดจำกัดไฟล์รูปภาพและการตั้งค่าโซน
     */
    private const KILOBYTES_PER_MEGABYTE = 1024;

    private const DEFAULT_MAX_IMAGE_MB = 5;

    private const DEFAULT_POSTER_MIN_WIDTH = 500;

    private const DEFAULT_POSTER_MIN_HEIGHT = 750;

    private const DEFAULT_SEAT_MAP_MIN_WIDTH = 400;

    private const DEFAULT_SEAT_MAP_MIN_HEIGHT = 400;

    private const MAX_ZONE_PRICE = 9999999.99;

    private const MAX_STANDING_CAPACITY = 100000;

    private const DEFAULT_MAX_ROWS = 100;

    private const DEFAULT_MAX_SEATS_PER_ROW = 200;

    private const MAX_SEAT_NUMBER = 2147483647;

    private const MAX_ROW_LABEL_LENGTH = 50;

    private const MIN_TICKET_LIMIT = 1;

    private const DEFAULT_MAX_TICKET_LIMIT = 4;

    private const MIN_POSITIVE_INTEGER = 1;

    /**
     * โหมดการเปิดจำหน่ายที่รองรับ
     */
    public const SALE_MODE_UNPUBLISHED = Concert::SALE_MODE_UNPUBLISHED;

    public const SALE_MODE_NOW = Concert::SALE_MODE_NOW;

    public const SALE_MODE_SCHEDULED = Concert::SALE_MODE_SCHEDULED;

    /**
     * ขอบเขตหมายเลขขั้นตอนของฟอร์ม
     */
    private const STEP_INFO = 1;

    private const STEP_SEATING = 2;

    private const STEP_SALE = 3;

    /**
     * รายการโซนที่ผ่านการถอดรหัสและตรวจสอบแล้ว
     */
    private array $validatedZones = [];

    /**
     * authorize()
     * ตรวจสอบสิทธิ์ว่าผู้ใช้เข้าสู่ระบบและสังกัดองค์กรผู้จัดงานแล้ว
     *
     * @return bool true เมื่อมีองค์กรผูกกับบัญชีผู้จัดงาน
     */
    public function authorize(): bool
    {
        $user = Auth::user();

        return $user !== null && (int) $user->u_organization_id >= self::MIN_POSITIVE_INTEGER;
    }

    /**
     * rules()
     * กำหนดกฎการตรวจสอบข้อมูลนำเข้าทั้ง 3 ขั้นตอนของการสร้างคอนเสิร์ต
     *
     * @return array<string, mixed> ชุดกฎการตรวจสอบข้อมูล
     */
    public function rules(): array
    {
        $posterMaxKilobytes = (int) config('concert.poster.max_size_mb', self::DEFAULT_MAX_IMAGE_MB) * self::KILOBYTES_PER_MEGABYTE;
        $posterMinWidth = (int) config('concert.poster.min_width', self::DEFAULT_POSTER_MIN_WIDTH);
        $posterMinHeight = (int) config('concert.poster.min_height', self::DEFAULT_POSTER_MIN_HEIGHT);

        $seatMapMaxKilobytes = (int) config('concert.seat_map.max_size_mb', self::DEFAULT_MAX_IMAGE_MB) * self::KILOBYTES_PER_MEGABYTE;
        $seatMapMinWidth = (int) config('concert.seat_map.min_width', self::DEFAULT_SEAT_MAP_MIN_WIDTH);
        $seatMapMinHeight = (int) config('concert.seat_map.min_height', self::DEFAULT_SEAT_MAP_MIN_HEIGHT);

        $minTicketLimit = (int) config('concert.min_ticket_per_order', self::MIN_TICKET_LIMIT);
        $maxTicketLimit = (int) config('concert.max_ticket_per_order', self::DEFAULT_MAX_TICKET_LIMIT);

        return [
            'name' => ['required', 'string', 'max:' . self::MAX_TEXT_LENGTH],
            'artist' => ['required', 'string', 'max:' . self::MAX_TEXT_LENGTH],
            'venue' => ['required', 'string', 'max:' . self::MAX_VENUE_LENGTH],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'event_time' => ['required', 'date_format:H:i'],
            'description' => ['required', 'string', 'max:' . self::MAX_DESCRIPTION_LENGTH],
            'phone' => ['nullable', 'string', 'max:' . self::MAX_PHONE_LENGTH],
            'email' => ['nullable', 'email', 'max:' . self::MAX_TEXT_LENGTH],
            'facebook' => ['nullable', 'string', 'max:' . self::MAX_TEXT_LENGTH],
            'line' => ['nullable', 'string', 'max:' . self::MAX_TEXT_LENGTH],
            'poster' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png',
                'max:' . $posterMaxKilobytes,
                "dimensions:min_width={$posterMinWidth},min_height={$posterMinHeight}",
            ],
            'seat_map' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png',
                'max:' . $seatMapMaxKilobytes,
                "dimensions:min_width={$seatMapMinWidth},min_height={$seatMapMinHeight}",
            ],
            'zones_json' => ['required', 'json'],
            'sale_mode' => [
                'required',
                Rule::in([
                    self::SALE_MODE_UNPUBLISHED,
                    self::SALE_MODE_NOW,
                    self::SALE_MODE_SCHEDULED,
                ]),
            ],
            'sale_start_date' => [
                'nullable',
                'required_if:sale_mode,' . self::SALE_MODE_SCHEDULED,
                'date_format:Y-m-d',
            ],
            'sale_start_time' => [
                'nullable',
                'required_if:sale_mode,' . self::SALE_MODE_SCHEDULED,
                'date_format:H:i',
            ],
            'sale_end_date' => ['required', 'date_format:Y-m-d'],
            'sale_end_time' => ['required', 'date_format:H:i'],
            'max_ticket_per_order' => [
                'required',
                'integer',
                'min:' . $minTicketLimit,
                'max:' . $maxTicketLimit,
            ],
        ];
    }

    /**
     * messages()
     * กำหนดข้อความแจ้งเตือนข้อผิดพลาดภาษาไทยให้สื่อความหมายชัดเจน
     *
     * @return array<string, string> ข้อความแจ้งเตือนตามฟิลด์และกฎ
     */
    public function messages(): array
    {
        $posterMaxSizeMb = (int) config('concert.poster.max_size_mb', self::DEFAULT_MAX_IMAGE_MB);
        $posterMinWidth = (int) config('concert.poster.min_width', self::DEFAULT_POSTER_MIN_WIDTH);
        $posterMinHeight = (int) config('concert.poster.min_height', self::DEFAULT_POSTER_MIN_HEIGHT);
        $seatMapMaxSizeMb = (int) config('concert.seat_map.max_size_mb', self::DEFAULT_MAX_IMAGE_MB);
        $seatMapMinWidth = (int) config('concert.seat_map.min_width', self::DEFAULT_SEAT_MAP_MIN_WIDTH);
        $seatMapMinHeight = (int) config('concert.seat_map.min_height', self::DEFAULT_SEAT_MAP_MIN_HEIGHT);
        $minTicketLimit = (int) config('concert.min_ticket_per_order', self::MIN_TICKET_LIMIT);
        $maxTicketLimit = (int) config('concert.max_ticket_per_order', self::DEFAULT_MAX_TICKET_LIMIT);

        return [
            'name.required' => 'กรุณาระบุชื่อคอนเสิร์ต',
            'artist.required' => 'กรุณาระบุชื่อศิลปิน',
            'venue.required' => 'กรุณาระบุสถานที่จัดแสดง',
            'event_date.required' => 'กรุณาระบุวันที่จัดงาน',
            'event_date.date_format' => 'รูปแบบวันที่จัดงานไม่ถูกต้อง',
            'event_time.required' => 'กรุณาระบุเวลาเริ่มแสดง',
            'event_time.date_format' => 'รูปแบบเวลาเริ่มแสดงไม่ถูกต้อง',
            'description.required' => 'กรุณาระบุรายละเอียดคอนเสิร์ต',
            'email.email' => 'รูปแบบอีเมลติดต่อไม่ถูกต้อง',
            'poster.required' => 'กรุณาอัปโหลดรูปภาพโปสเตอร์คอนเสิร์ต',
            'poster.image' => 'ไฟล์โปสเตอร์ต้องเป็นรูปภาพเท่านั้น',
            'poster.mimes' => 'รูปภาพโปสเตอร์รองรับเฉพาะไฟล์ .JPG และ .PNG เท่านั้น',
            'poster.max' => "ขนาดไฟล์โปสเตอร์ต้องไม่เกิน {$posterMaxSizeMb} MB",
            'poster.dimensions' => "ขนาดรูปภาพโปสเตอร์ต้องไม่ต่ำกว่า {$posterMinWidth} × {$posterMinHeight} px",
            'seat_map.required' => 'กรุณาอัปโหลดรูปภาพผังอ้างอิงสำหรับผู้จองตั๋ว',
            'seat_map.image' => 'ไฟล์ผังที่นั่งต้องเป็นรูปภาพเท่านั้น',
            'seat_map.mimes' => 'รูปภาพผังที่นั่งรองรับเฉพาะไฟล์ .JPG และ .PNG เท่านั้น',
            'seat_map.max' => "ขนาดไฟล์ผังที่นั่งต้องไม่เกิน {$seatMapMaxSizeMb} MB",
            'seat_map.dimensions' => "ขนาดรูปภาพผังที่นั่งต้องไม่ต่ำกว่า {$seatMapMinWidth} × {$seatMapMinHeight} px",
            'zones_json.required' => 'กรุณาเพิ่มโซนอย่างน้อย 1 โซน',
            'zones_json.json' => 'รูปแบบข้อมูลโซนไม่ถูกต้อง',
            'sale_mode.required' => 'กรุณาเลือกโหมดการเปิดจำหน่ายตั๋ว',
            'sale_mode.in' => 'โหมดการเปิดจำหน่ายที่เลือกไม่ถูกต้อง',
            'sale_start_date.required_if' => 'กรุณาระบุวันที่เริ่มเปิดขาย',
            'sale_start_date.date_format' => 'รูปแบบวันที่เริ่มเปิดขายไม่ถูกต้อง',
            'sale_start_time.required_if' => 'กรุณาระบุเวลาที่เริ่มเปิดขาย',
            'sale_start_time.date_format' => 'รูปแบบเวลาที่เริ่มเปิดขายไม่ถูกต้อง',
            'sale_end_date.required' => 'กรุณาระบุวันที่ปิดระบบจำหน่ายตั๋ว',
            'sale_end_date.date_format' => 'รูปแบบวันที่ปิดระบบจำหน่ายตั๋วไม่ถูกต้อง',
            'sale_end_time.required' => 'กรุณาระบุเวลาที่ปิดระบบจำหน่ายตั๋ว',
            'sale_end_time.date_format' => 'รูปแบบเวลาที่ปิดระบบจำหน่ายตั๋วไม่ถูกต้อง',
            'max_ticket_per_order.required' => 'กรุณาระบุจำนวนตั๋วสูงสุดต่อ 1 การทำรายการ',
            'max_ticket_per_order.integer' => 'จำนวนตั๋วสูงสุดต่อ 1 การทำรายการต้องเป็นตัวเลขจำนวนเต็ม',
            'max_ticket_per_order.min' => "จำนวนตั๋วสูงสุดต่อ 1 การทำรายการต้องมีอย่างน้อย {$minTicketLimit} ใบ",
            'max_ticket_per_order.max' => "จำนวนตั๋วสูงสุดต่อ 1 การทำรายการต้องไม่เกิน {$maxTicketLimit} ใบ",
        ];
    }

    /**
     * withValidator($validator)
     * ตรวจสอบเงื่อนไขเชิงธุรกิจเพิ่มเติมหลังผ่านกฎพื้นฐานแล้ว
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @return void ไม่มีค่าส่งกลับ
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateDescriptionContent($validator);
            $this->validateContactChannels($validator);
            $this->validateZoneList($validator);
            $this->validateSaleWindow($validator);
            $this->syncFailedStepToInput($validator);
        });
    }

    /**
     * getValidatedZones()
     * คืนค่ารายการโซนที่ผ่านการตรวจสอบและจัดโครงสร้างแล้ว
     *
     * @return array<int, array<string, mixed>> รายการโซนที่พร้อมบันทึก
     */
    public function getValidatedZones(): array
    {
        return $this->validatedZones;
    }

    /**
     * validateDescriptionContent($validator)
     * ตรวจสอบว่ารายละเอียดคอนเสิร์ตมีเนื้อหาข้อความจริง ไม่ใช่เพียงแท็ก HTML เปล่า
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @return void ไม่มีค่าส่งกลับ
     */
    private function validateDescriptionContent(Validator $validator): void
    {
        $rawDescription = (string) $this->input('description', '');
        $plainDescription = trim(html_entity_decode(strip_tags($rawDescription), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($plainDescription === '') {
            $validator->errors()->add('description', 'กรุณาระบุรายละเอียดคอนเสิร์ต');
        }
    }

    /**
     * validateContactChannels($validator)
     * ตรวจสอบว่าผู้จัดระบุช่องทางการติดต่ออย่างน้อย 1 ช่องทาง
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @return void ไม่มีค่าส่งกลับ
     */
    private function validateContactChannels(Validator $validator): void
    {
        $contactFields = ['phone', 'line', 'facebook', 'email'];

        foreach ($contactFields as $contactField) {
            if (filled($this->input($contactField))) {
                return;
            }
        }

        $validator->errors()->add('phone', 'กรุณาระบุช่องทางการติดต่ออย่างน้อย 1 ช่องทาง');
    }

    /**
     * validateZoneList($validator)
     * ถอดรหัสและตรวจสอบโครงสร้างโซน ผังที่นั่ง และจำนวนความจุจาก JSON
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @return void ไม่มีค่าส่งกลับ
     */
    private function validateZoneList(Validator $validator): void
    {
        /* --- Start: ถอดรหัสและตรวจความถูกต้องของรายการโซนทั้งหมด --- */
        $rawZones = json_decode((string) $this->input('zones_json', ''), true);

        if (! is_array($rawZones) || count($rawZones) < self::MIN_POSITIVE_INTEGER) {
            $validator->errors()->add('zones', 'กรุณาเพิ่มโซนอย่างน้อย 1 โซน');

            return;
        }

        $normalizedZones = [];
        $usedZoneNames = [];

        foreach ($rawZones as $zonePosition => $zoneInput) {
            $zoneLabel = 'โซนลำดับที่ ' . ($zonePosition + 1);

            if (! is_array($zoneInput)) {
                $validator->errors()->add('zones', "{$zoneLabel}: รูปแบบข้อมูลโซนไม่ถูกต้อง");

                return;
            }

            $normalizedZone = $this->validateSingleZone($validator, $zoneInput, $zoneLabel, $usedZoneNames);
            if ($normalizedZone === null) {
                return;
            }

            $normalizedZones[] = $normalizedZone;
        }

        $this->validatedZones = $normalizedZones;
        /* --- End: ถอดรหัสและตรวจความถูกต้องของรายการโซนทั้งหมด --- */
    }

    /**
     * validateSingleZone($validator, $zoneInput, $zoneLabel, $usedZoneNames)
     * ตรวจสอบข้อมูลของโซนเดี่ยวทั้งแบบโซนยืนและโซนนั่ง
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @param  array<string, mixed>  $zoneInput  ข้อมูลโซนที่ส่งมาจากหน้าฟอร์ม
     * @param  string  $zoneLabel  ป้ายระบุลำดับโซนสำหรับแสดงข้อผิดพลาด
     * @param  array<string, bool>  $usedZoneNames  รายชื่อโซนที่ถูกใช้งานแล้วแบบไม่คำนึงถึงตัวพิมพ์
     * @return array<string, mixed>|null ข้อมูลโซนที่จัดโครงสร้างแล้ว หรือ null เมื่อไม่ผ่าน
     */
    private function validateSingleZone(
        Validator $validator,
        array $zoneInput,
        string $zoneLabel,
        array &$usedZoneNames
    ): ?array {
        $zoneName = trim((string) ($zoneInput['name'] ?? ''));
        $zoneType = (string) ($zoneInput['zone_type'] ?? '');
        $zonePrice = $zoneInput['price'] ?? null;
        $zoneColor = (string) ($zoneInput['color'] ?? config('concert.default_zone_color', '#1D4ED8'));

        if ($zoneName === '' || mb_strlen($zoneName) > self::MAX_TEXT_LENGTH) {
            $validator->errors()->add(
                'zones',
                "{$zoneLabel}: กรุณาระบุชื่อโซนไม่เกิน " . self::MAX_TEXT_LENGTH . ' ตัวอักษร'
            );

            return null;
        }

        $normalizedNameKey = mb_strtolower($zoneName);
        if (isset($usedZoneNames[$normalizedNameKey])) {
            $validator->errors()->add('zones', "ชื่อโซน \"{$zoneName}\" ซ้ำกัน กรุณาใช้ชื่อโซนที่ไม่ซ้ำกัน");

            return null;
        }
        $usedZoneNames[$normalizedNameKey] = true;

        if (! in_array($zoneType, [Zone::TYPE_SEATED, Zone::TYPE_STANDING], true)) {
            $validator->errors()->add('zones', "โซน {$zoneName}: ประเภทโซนไม่ถูกต้อง");

            return null;
        }

        if (! is_numeric($zonePrice) || (float) $zonePrice < 0 || (float) $zonePrice > self::MAX_ZONE_PRICE) {
            $validator->errors()->add('zones', "โซน {$zoneName}: กรุณาระบุราคาตั๋วที่ถูกต้อง");

            return null;
        }

        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $zoneColor)) {
            $zoneColor = (string) config('concert.default_zone_color', '#1D4ED8');
        }

        if ($zoneType === Zone::TYPE_STANDING) {
            return $this->validateStandingZone($validator, $zoneInput, $zoneName, (float) $zonePrice, $zoneColor);
        }

        return $this->validateSeatedZone($validator, $zoneInput, $zoneName, (float) $zonePrice, $zoneColor);
    }

    /**
     * validateStandingZone($validator, $zoneInput, $zoneName, $zonePrice, $zoneColor)
     * ตรวจสอบความจุและจัดเตรียมข้อมูลสำหรับโซนยืน
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @param  array<string, mixed>  $zoneInput  ข้อมูลโซนดิบจากฟอร์ม
     * @param  string  $zoneName  ชื่อโซน
     * @param  float  $zonePrice  ราคาตั๋วของโซน
     * @param  string  $zoneColor  รหัสสีประจำโซน
     * @return array<string, mixed>|null ข้อมูลโซนยืนที่พร้อมบันทึก หรือ null เมื่อไม่ผ่าน
     */
    private function validateStandingZone(
        Validator $validator,
        array $zoneInput,
        string $zoneName,
        float $zonePrice,
        string $zoneColor
    ): ?array {
        $capacity = $this->parseBoundedInteger(
            $zoneInput['capacity'] ?? null,
            self::MIN_POSITIVE_INTEGER,
            self::MAX_STANDING_CAPACITY
        );

        if ($capacity === null) {
            $validator->errors()->add('zones', "โซน {$zoneName}: ความจุโซนยืนต้องเป็นจำนวนเต็มระหว่าง 1 ถึง 100,000 คน");

            return null;
        }

        return [
            'name' => $zoneName,
            'zone_type' => Zone::TYPE_STANDING,
            'pattern_type' => null,
            'prefix' => null,
            'price' => round($zonePrice, 2),
            'capacity' => $capacity,
            'total_rows' => null,
            'seats_per_row' => null,
            'seat_number_start' => self::MIN_POSITIVE_INTEGER,
            'row_alphabet_start' => 'A',
            'color' => strtoupper($zoneColor),
            'custom_items' => [],
            'matrix_rows' => [],
        ];
    }

    /**
     * validateSeatedZone($validator, $zoneInput, $zoneName, $zonePrice, $zoneColor)
     * ตรวจสอบผังที่นั่ง แถว และที่นั่งเปิดขายสำหรับโซนนั่ง
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @param  array<string, mixed>  $zoneInput  ข้อมูลโซนดิบจากฟอร์ม
     * @param  string  $zoneName  ชื่อโซน
     * @param  float  $zonePrice  ราคาตั๋วของโซน
     * @param  string  $zoneColor  รหัสสีประจำโซน
     * @return array<string, mixed>|null ข้อมูลโซนนั่งที่พร้อมบันทึก หรือ null เมื่อไม่ผ่าน
     */
    private function validateSeatedZone(
        Validator $validator,
        array $zoneInput,
        string $zoneName,
        float $zonePrice,
        string $zoneColor
    ): ?array {
        $patternType = $zoneInput['pattern_type'] ?? null;
        if ($patternType !== null && ! in_array($patternType, Zone::PATTERN_TYPES, true)) {
            $validator->errors()->add('zones', "โซน {$zoneName}: รูปแบบการตั้งชื่อแถวไม่ถูกต้อง");

            return null;
        }

        $matrixRows = $zoneInput['matrix_rows'] ?? null;
        $maxRows = (int) config('concert.max_total_rows', self::DEFAULT_MAX_ROWS);
        $maxSeatsPerRow = (int) config('concert.max_seats_per_row', self::DEFAULT_MAX_SEATS_PER_ROW);

        if (! is_array($matrixRows) || ! array_is_list($matrixRows) || count($matrixRows) < self::MIN_POSITIVE_INTEGER || count($matrixRows) > $maxRows) {
            $validator->errors()->add('zones', "โซน {$zoneName}: กรุณาสร้างผังที่นั่งอย่างน้อย 1 แถวและไม่เกิน {$maxRows} แถว");

            return null;
        }

        $rawSeatNumberStart = array_key_exists('seat_number_start', $zoneInput)
            ? $zoneInput['seat_number_start']
            : self::MIN_POSITIVE_INTEGER;
        $seatNumberStart = $this->parseBoundedInteger(
            $rawSeatNumberStart,
            self::MIN_POSITIVE_INTEGER,
            self::MAX_SEAT_NUMBER
        );
        if ($seatNumberStart === null) {
            $validator->errors()->add(
                'zones',
                "โซน {$zoneName}: หมายเลขที่นั่งเริ่มต้นต้องเป็นจำนวนเต็มระหว่าง 1 ถึง " . number_format(self::MAX_SEAT_NUMBER)
            );

            return null;
        }

        $hasSeatsPerRow = array_key_exists('seats_per_row', $zoneInput);
        $seatsPerRow = $hasSeatsPerRow
            ? $this->parseBoundedInteger($zoneInput['seats_per_row'], self::MIN_POSITIVE_INTEGER, $maxSeatsPerRow)
            : null;
        if ($hasSeatsPerRow && $seatsPerRow === null) {
            $validator->errors()->add(
                'zones',
                "โซน {$zoneName}: จำนวนที่นั่งต่อแถวต้องเป็นจำนวนเต็มระหว่าง 1 ถึง {$maxSeatsPerRow}"
            );

            return null;
        }

        $declaredCapacity = null;
        if (array_key_exists('capacity', $zoneInput)) {
            $declaredCapacity = $this->parseBoundedInteger(
                $zoneInput['capacity'],
                0,
                $maxRows * $maxSeatsPerRow
            );
            if ($declaredCapacity === null) {
                $validator->errors()->add(
                    'zones',
                    "โซน {$zoneName}: ความจุโซนนั่งต้องเป็นจำนวนเต็มระหว่าง 0 ถึง " . ($maxRows * $maxSeatsPerRow) . ' ที่นั่ง'
                );

                return null;
            }
        }

        $normalizedRows = [];
        $usedRowLabels = [];
        $availableSeatCount = 0;

        foreach ($matrixRows as $rowIndex => $rowInput) {
            $rowNumber = $rowIndex + 1;
            $rowLabel = is_array($rowInput) ? trim((string) ($rowInput['row'] ?? '')) : '';
            $seats = is_array($rowInput) ? ($rowInput['seats'] ?? null) : null;

            if ($rowLabel === '' || mb_strlen($rowLabel, 'UTF-8') > self::MAX_ROW_LABEL_LENGTH) {
                $validator->errors()->add(
                    'zones',
                    "โซน {$zoneName} แถวที่ {$rowNumber}: ชื่อแถวต้องมีความยาวไม่เกิน " . self::MAX_ROW_LABEL_LENGTH . ' ตัวอักษร'
                );

                return null;
            }

            if (! is_array($seats) || ! array_is_list($seats) || count($seats) < self::MIN_POSITIVE_INTEGER || count($seats) > $maxSeatsPerRow) {
                $validator->errors()->add('zones', "โซน {$zoneName} แถวที่ {$rowNumber}: ข้อมูลแถวหรือจำนวนที่นั่งไม่ถูกต้อง");

                return null;
            }

            $seatsPerRow ??= count($seats);
            if ($seatsPerRow !== null && count($seats) !== $seatsPerRow) {
                $validator->errors()->add(
                    'zones',
                    "โซน {$zoneName} แถวที่ {$rowNumber}: ต้องมีที่นั่ง {$seatsPerRow} ที่ ตามจำนวนที่นั่งต่อแถวที่กำหนด"
                );

                return null;
            }

            $normalizedRowLabel = mb_strtolower($rowLabel, 'UTF-8');
            if (isset($usedRowLabels[$normalizedRowLabel])) {
                $firstRow = $usedRowLabels[$normalizedRowLabel];
                $validator->errors()->add(
                    'zones',
                    "โซน {$zoneName} แถวที่ {$rowNumber} (\"{$rowLabel}\"): ชื่อแถวซ้ำกับแถวที่ {$firstRow['rowNumber']} (\"{$firstRow['label']}\")"
                );

                return null;
            }
            $usedRowLabels[$normalizedRowLabel] = [
                'rowNumber' => $rowNumber,
                'label' => $rowLabel,
            ];

            $normalizedSeats = [];
            $seatOffset = 0;

            foreach ($seats as $seatInput) {
                $seatNumber = is_array($seatInput)
                    ? $this->parseBoundedInteger($seatInput['number'] ?? null, self::MIN_POSITIVE_INTEGER, self::MAX_SEAT_NUMBER)
                    : null;
                if ($seatNumber === null) {
                    $validator->errors()->add(
                        'zones',
                        "โซน {$zoneName} แถว {$rowLabel}: หมายเลขที่นั่งต้องเป็นจำนวนเต็มระหว่าง 1 ถึง " . number_format(self::MAX_SEAT_NUMBER)
                    );

                    return null;
                }

                if ($seatNumber !== $seatNumberStart + $seatOffset) {
                    $validator->errors()->add(
                        'zones',
                        "โซน {$zoneName} แถว {$rowLabel}: หมายเลขที่นั่งต้องเรียงต่อเนื่องโดยเริ่มจาก {$seatNumberStart}"
                    );

                    return null;
                }

                $rawStatus = strtoupper((string) ($seatInput['status'] ?? Seat::SEAT_AVAILABLE));
                $seatStatus = $rawStatus === Seat::SEAT_UNAVAILABLE
                    ? Seat::SEAT_UNAVAILABLE
                    : Seat::SEAT_AVAILABLE;

                if ($seatStatus === Seat::SEAT_AVAILABLE) {
                    $availableSeatCount += 1;
                }

                $normalizedSeats[] = [
                    'number' => $seatNumber,
                    'status' => $seatStatus,
                ];
                $seatOffset += 1;
            }

            $normalizedRows[] = [
                'row' => $rowLabel,
                'seats' => $normalizedSeats,
            ];
        }

        $databaseDuplicate = $this->findDatabaseEquivalentDuplicateRow($normalizedRows);
        if ($databaseDuplicate !== null) {
            $firstRowIndex = (int) $databaseDuplicate->first_row_number - 1;
            $duplicateRowIndex = (int) $databaseDuplicate->duplicate_row_number - 1;
            $firstRowLabel = $normalizedRows[$firstRowIndex]['row'];
            $duplicateRowLabel = $normalizedRows[$duplicateRowIndex]['row'];

            $validator->errors()->add(
                'zones',
                "โซน {$zoneName} แถวที่ " . ($duplicateRowIndex + 1) . " (\"{$duplicateRowLabel}\"): "
                . 'ชื่อแถวซ้ำกับแถวที่ ' . ($firstRowIndex + 1) . " (\"{$firstRowLabel}\")"
            );

            return null;
        }

        if ($availableSeatCount < self::MIN_POSITIVE_INTEGER) {
            $validator->errors()->add('zones', "โซน {$zoneName}: ต้องมีที่นั่งที่เปิดให้บริการอย่างน้อย 1 ที่นั่ง");

            return null;
        }

        if ($seatNumberStart > self::MAX_SEAT_NUMBER - ($seatsPerRow - 1)) {
            $validator->errors()->add(
                'zones',
                "โซน {$zoneName}: ช่วงหมายเลขที่นั่งเกินขอบเขตจำนวนเต็มของฐานข้อมูล"
            );

            return null;
        }

        if ($declaredCapacity !== null && $declaredCapacity !== $availableSeatCount) {
            $validator->errors()->add(
                'zones',
                "โซน {$zoneName}: ความจุที่ระบุต้องตรงกับจำนวนที่นั่งที่เปิดให้บริการ ({$availableSeatCount} ที่นั่ง)"
            );

            return null;
        }

        $rowAlphabetStart = trim((string) ($zoneInput['row_alphabet_start'] ?? 'A'));
        $customItems = is_array($zoneInput['custom_items'] ?? null)
            ? array_values(array_filter(array_map('strval', $zoneInput['custom_items']), static fn (string $item): bool => trim($item) !== ''))
            : [];

        return [
            'name' => $zoneName,
            'zone_type' => Zone::TYPE_SEATED,
            'pattern_type' => $patternType,
            'prefix' => $patternType === Zone::PATTERN_PREFIX_AUTO_ALPHA ? trim((string) ($zoneInput['prefix'] ?? '')) : null,
            'price' => round($zonePrice, 2),
            'capacity' => $availableSeatCount,
            'total_rows' => count($normalizedRows),
            'seats_per_row' => $seatsPerRow,
            'seat_number_start' => $seatNumberStart,
            'row_alphabet_start' => $rowAlphabetStart !== '' ? strtoupper($rowAlphabetStart) : 'A',
            'color' => strtoupper($zoneColor),
            'custom_items' => $customItems,
            'matrix_rows' => $normalizedRows,
        ];
    }

    /**
     * parseBoundedInteger($value, $minimum, $maximum)
     * ตรวจรูปแบบจำนวนเต็มและขอบเขตก่อนนำค่าไป normalize หรือบันทึก
     *
     * @param  mixed  $value  ค่าที่รับจากคำขอ
     * @param  int  $minimum  ค่าต่ำสุดที่อนุญาต
     * @param  int  $maximum  ค่าสูงสุดที่อนุญาต
     * @return int|null จำนวนเต็มที่ผ่านการตรวจสอบ หรือ null เมื่อไม่ถูกต้อง
     */
    private function parseBoundedInteger(mixed $value, int $minimum, int $maximum): ?int
    {
        if (is_int($value)) {
            return $value >= $minimum && $value <= $maximum ? $value : null;
        }

        if (! is_string($value)) {
            return null;
        }

        $integerValue = filter_var($value, FILTER_VALIDATE_INT);

        return $integerValue !== false && $integerValue >= $minimum && $integerValue <= $maximum
            ? $integerValue
            : null;
    }

    /**
     * findDatabaseEquivalentDuplicateRow($rows)
     * ตรวจชื่อแถวซ้ำตาม collation เดียวกับ unique index ของฐานข้อมูล
     *
     * @param  array<int, array{row: string, seats: array<int, array{number: int, status: string}>}>  $rows  แถวที่ผ่าน validation เบื้องต้น
     * @return object|null ข้อมูลลำดับแถวที่ซ้ำ หรือ null เมื่อไม่ซ้ำ
     */
    private function findDatabaseEquivalentDuplicateRow(array $rows): ?object
    {
        if (DB::connection()->getDriverName() !== 'mysql' || count($rows) < 2) {
            return null;
        }

        $rowLabelsQuery = DB::query()->selectRaw('? AS row_label, ? AS row_number', [
            $rows[0]['row'],
            1,
        ]);

        foreach (array_slice($rows, 1, null, true) as $rowIndex => $rowData) {
            $rowLabelsQuery->unionAll(
                DB::query()->selectRaw('? AS row_label, ? AS row_number', [
                    $rowData['row'],
                    $rowIndex + 1,
                ])
            );
        }

        return DB::query()
            ->fromSub($rowLabelsQuery, 'seat_rows')
            ->selectRaw('MIN(row_number) AS first_row_number, MAX(row_number) AS duplicate_row_number')
            ->groupByRaw('row_label COLLATE utf8mb4_0900_ai_ci')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('duplicate_row_number')
            ->first();
    }

    /**
     * validateSaleWindow($validator)
     * ตรวจสอบความสอดคล้องของวันเวลาจัดแสดง วันเวลาเปิดขาย และวันเวลาปิดขาย
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @return void ไม่มีค่าส่งกลับ
     */
    private function validateSaleWindow(Validator $validator): void
    {
        /* --- Start: ตรวจสอบความสัมพันธ์ของช่วงเวลาเปิด-ปิดการจำหน่ายและวันแสดง --- */
        $eventDatetime = $validator->errors()->has('event_date') || $validator->errors()->has('event_time')
            ? null
            : $this->parseDateTimePair($this->input('event_date'), $this->input('event_time'));
        $saleEndDatetime = $validator->errors()->has('sale_end_date') || $validator->errors()->has('sale_end_time')
            ? null
            : $this->parseDateTimePair($this->input('sale_end_date'), $this->input('sale_end_time'));
        $currentDatetime = Carbon::now(config('app.timezone'));

        if ($eventDatetime !== null && $eventDatetime->lessThanOrEqualTo($currentDatetime)) {
            $validator->errors()->add('event_date', 'วันและเวลาเริ่มแสดงต้องอยู่หลังเวลาปัจจุบัน');
        }

        if ($eventDatetime !== null && $saleEndDatetime !== null && $saleEndDatetime->greaterThan($eventDatetime)) {
            $validator->errors()->add('sale_end_date', 'วันและเวลาปิดจำหน่ายต้องไม่เกินวันและเวลาเริ่มแสดง');
        }

        $saleMode = (string) $this->input('sale_mode');

        if (
            $saleMode === self::SALE_MODE_NOW
            && $saleEndDatetime !== null
            && $saleEndDatetime->lessThanOrEqualTo($currentDatetime)
        ) {
            $validator->errors()->add('sale_end_date', 'เมื่อเปิดจำหน่ายทันที วันและเวลาปิดจำหน่ายต้องอยู่ในอนาคต');
        }

        if ($saleMode === self::SALE_MODE_SCHEDULED) {
            $saleStartDatetime = $validator->errors()->has('sale_start_date') || $validator->errors()->has('sale_start_time')
                ? null
                : $this->parseDateTimePair($this->input('sale_start_date'), $this->input('sale_start_time'));

            if ($saleStartDatetime !== null && $saleStartDatetime->lessThan($currentDatetime)) {
                $validator->errors()->add('sale_start_date', 'วันและเวลาเริ่มเปิดขายต้องไม่อยู่ก่อนเวลาปัจจุบัน');
            }

            if ($saleStartDatetime !== null && $saleEndDatetime !== null && $saleEndDatetime->lessThan($saleStartDatetime)) {
                $validator->errors()->add('sale_end_date', 'วันและเวลาปิดจำหน่ายต้องไม่ก่อนวันและเวลาเริ่มเปิดขาย');
            }
        }
        /* --- End: ตรวจสอบความสัมพันธ์ของช่วงเวลาเปิด-ปิดการจำหน่ายและวันแสดง --- */
    }

    /**
     * parseDateTimePair($dateValue, $timeValue)
     * แปลงคู่ค่าวันที่และเวลาจากฟอร์มให้เป็นอินสแตนซ์ Carbon
     *
     * @param  mixed  $dateValue  วันที่ในรูปแบบ Y-m-d
     * @param  mixed  $timeValue  เวลาในรูปแบบ H:i
     * @return Carbon|null วันและเวลาที่แปลงแล้ว หรือ null เมื่อรูปแบบไม่ถูกต้อง
     */
    private function parseDateTimePair(mixed $dateValue, mixed $timeValue): ?Carbon
    {
        if (! is_string($dateValue) || ! is_string($timeValue) || $dateValue === '' || $timeValue === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d H:i', "{$dateValue} {$timeValue}", config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * syncFailedStepToInput($validator)
     * ระบุหมายเลขขั้นตอนที่มีข้อผิดพลาดแรกลงในคำขอเพื่อให้ฟอร์มเปิดกลับไปยังขั้นตอนนั้น
     *
     * @param  Validator  $validator  ตัวตรวจสอบความถูกต้องของข้อมูล
     * @return void ไม่มีค่าส่งกลับ
     */
    private function syncFailedStepToInput(Validator $validator): void
    {
        if ($validator->errors()->isEmpty()) {
            return;
        }

        $errorKeys = $validator->errors()->keys();
        $stepOneFields = ['name', 'artist', 'venue', 'event_date', 'event_time', 'description', 'phone', 'email', 'facebook', 'line', 'poster'];
        $stepTwoFields = ['seat_map', 'zones_json', 'zones'];

        $failedStep = self::STEP_SALE;

        if (array_intersect($errorKeys, $stepOneFields) !== []) {
            $failedStep = self::STEP_INFO;
        } elseif (array_intersect($errorKeys, $stepTwoFields) !== []) {
            $failedStep = self::STEP_SEATING;
        }

        $this->merge(['_active_step' => $failedStep]);
    }
}
