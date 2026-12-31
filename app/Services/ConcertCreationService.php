<?php

/**
 * ConcertCreationService
 * จัดการการบันทึกข้อมูลคอนเสิร์ต โซน ที่นั่ง และไฟล์รูปภาพใน Transaction เดียว
 * Author : 67160308 สิรวิชญ์ สุภาผล
 * Created : 07/12/2569
 * Updated : 31/12/2569 67160300 มนพัทธ์ สุธัญไพศาล
 */

namespace App\Services;

use App\Models\Concert;
use App\Models\Seat;
use App\Models\Zone;
use App\Models\ZoneInventory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ConcertCreationService
{
    /**
     * โฟลเดอร์จัดเก็บรูปภาพบน disk สาธารณะ
     */
    private const PUBLIC_DISK = 'public';

    private const CONCERT_DIRECTORY = 'concerts';

    /**
     * รูปแบบรหัสคอนเสิร์ต (ตัวอักษรนำหน้า + ตัวเลข 6 หลัก ตาม Public Code Spec)
     */
    private const CONCERT_CODE_PREFIX = 'C';

    private const CONCERT_CODE_MIN = 1;

    private const CONCERT_CODE_MAX = 999999;

    private const CONCERT_CODE_PAD_LENGTH = 6;

    /**
     * ขนาดชุดการบันทึกแถวที่นั่งแบบ batch และค่าเริ่มต้นของโซน
     */
    private const SEAT_INSERT_CHUNK_SIZE = 500;

    private const DEFAULT_SEAT_NUMBER_START = 1;

    private const DEFAULT_ROW_ALPHABET_START = 'A';

    /**
     * แท็ก HTML ที่อนุญาตในรายละเอียดคอนเสิร์ตจาก Rich Text Editor
     */
    private const ALLOWED_DESCRIPTION_TAGS = '<p><br><strong><b><em><i><u><s><ul><ol><li><span><div>';

    /**
     * ขนาดตัวอักษร (px) ที่ปุ่มใน Rich Text Editor เลือกได้
     */
    private const MIN_DESCRIPTION_FONT_SIZE_PX = 12;

    private const MAX_DESCRIPTION_FONT_SIZE_PX = 32;

    /**
     * createConcert($organizationId, $validatedData, $zones, $posterFile, $seatMapFile)
     * อัปโหลดรูปภาพและบันทึกคอนเสิร์ต พร้อมโซนและที่นั่งทั้งหมดภายใน Database Transaction
     *
     * @param  int  $organizationId  รหัสองค์กรผู้จัดงาน
     * @param  array<string, mixed>  $validatedData  ข้อมูลคอนเสิร์ตที่ผ่านการตรวจสอบแล้ว
     * @param  array<int, array<string, mixed>>  $zones  รายการโซนและผังที่นั่งที่ผ่านการตรวจสอบแล้ว
     * @param  UploadedFile  $posterFile  ไฟล์รูปภาพโปสเตอร์คอนเสิร์ต
     * @param  UploadedFile  $seatMapFile  ไฟล์รูปภาพผังที่นั่งอ้างอิง
     * @return Concert ข้อมูลคอนเสิร์ตที่บันทึกสำเร็จ
     *
     * @throws RuntimeException เมื่ออัปโหลดไฟล์หรือบันทึกฐานข้อมูลไม่สำเร็จ
     */
    public function createConcert(
        int $organizationId,
        array $validatedData,
        array $zones,
        UploadedFile $posterFile,
        UploadedFile $seatMapFile
    ): Concert {
        $imagePaths = [];
        $concertId = null;

        try {
            return DB::transaction(function () use (
                $organizationId,
                $validatedData,
                $zones,
                $posterFile,
                $seatMapFile,
                &$imagePaths,
                &$concertId
            ): Concert {
                $concertCode = $this->generateUniqueConcertCode();
                $saleSchedule = $this->resolveSaleSchedule($validatedData);

                $concert = Concert::query()->create([
                    'c_organization_id' => $organizationId,
                    'concert_code' => $concertCode,
                    'name' => trim((string) $validatedData['name']),
                    'artist' => trim((string) $validatedData['artist']),
                    'venue' => trim((string) $validatedData['venue']),
                    'event_datetime' => $this->combineDateTime(
                        (string) $validatedData['event_date'],
                        (string) $validatedData['event_time']
                    ),
                    'description' => $this->sanitizeDescription((string) $validatedData['description']),
                    'phone' => $this->normalizeOptionalText($validatedData['phone'] ?? null),
                    'email' => $this->normalizeOptionalText($validatedData['email'] ?? null),
                    'facebook' => $this->normalizeOptionalText($validatedData['facebook'] ?? null),
                    'line' => $this->normalizeOptionalText($validatedData['line'] ?? null),
                    'poster_path' => null,
                    'seat_map_image_path' => null,
                    'sale_start_datetime' => $saleSchedule['saleStartDatetime'],
                    'sale_end_datetime' => $saleSchedule['saleEndDatetime'],
                    'max_ticket_per_order' => (int) $validatedData['max_ticket_per_order'],
                    'status' => $saleSchedule['status'],
                ]);

                $concertId = (int) $concert->getKey();
                $imagePaths = $this->storeUploadedImages($concertId, $posterFile, $seatMapFile);

                $concert->update([
                    'poster_path' => $imagePaths['posterPath'],
                    'seat_map_image_path' => $imagePaths['seatMapPath'],
                ]);

                $this->createConcertZones($concert, $zones);

                return $concert;
            });
        } catch (Throwable $exception) {
            $this->cleanupUploadedFiles(array_values($imagePaths), $concertId);

            Log::error('ConcertCreationService::createConcert failed', [
                'organization_id' => $organizationId,
                'concert_id' => $concertId,
                'exception_type' => get_class($exception),
            ]);

            throw new RuntimeException('ไม่สามารถบันทึกข้อมูลคอนเสิร์ตลงฐานข้อมูลได้ กรุณาลองใหม่อีกครั้ง', 0, $exception);
        }
    }

    /**
     * storeUploadedImages($concertId, $posterFile, $seatMapFile)
     * จัดเก็บไฟล์รูปภาพไว้ในโฟลเดอร์ของคอนเสิร์ตบน disk สาธารณะ
     *
     * @param  int  $concertId  รหัสคอนเสิร์ตที่สร้างแล้ว
     * @param  UploadedFile  $posterFile  ไฟล์รูปภาพโปสเตอร์
     * @param  UploadedFile  $seatMapFile  ไฟล์รูปภาพผังที่นั่ง
     * @return array{posterPath: string, seatMapPath: string} เส้นทางไฟล์รูปภาพที่บันทึกแล้ว
     *
     * @throws RuntimeException เมื่อไม่สามารถบันทึกไฟล์รูปภาพได้
     */
    private function storeUploadedImages(int $concertId, UploadedFile $posterFile, UploadedFile $seatMapFile): array
    {
        $concertDirectory = self::CONCERT_DIRECTORY . '/' . $concertId;
        $posterPath = $posterFile->store($concertDirectory, self::PUBLIC_DISK);
        if (! is_string($posterPath) || $posterPath === '') {
            throw new RuntimeException('ไม่สามารถอัปโหลดไฟล์รูปภาพโปสเตอร์ได้');
        }

        try {
            $seatMapPath = $seatMapFile->store($concertDirectory, self::PUBLIC_DISK);
        } catch (Throwable $exception) {
            $this->cleanupUploadedFiles([$posterPath], $concertId);

            throw new RuntimeException('ไม่สามารถอัปโหลดไฟล์รูปภาพผังที่นั่งได้', 0, $exception);
        }

        if (! is_string($seatMapPath) || $seatMapPath === '') {
            $this->cleanupUploadedFiles([$posterPath], $concertId);
            throw new RuntimeException('ไม่สามารถอัปโหลดไฟล์รูปภาพผังที่นั่งได้');
        }

        return [
            'posterPath' => $posterPath,
            'seatMapPath' => $seatMapPath,
        ];
    }

    /**
     * cleanupUploadedFiles($paths, $concertId)
     * ลบไฟล์ที่อัปโหลดแล้วเมื่อการสร้างคอนเสิร์ตไม่สำเร็จ พร้อมบันทึกกรณี cleanup ล้มเหลว
     *
     * @param  array<int, string>  $paths  path ของไฟล์ที่ต้องลบ
     * @param  int|null  $concertId  รหัสคอนเสิร์ตที่เกี่ยวข้อง
     * @return void ไม่มีค่าส่งกลับ
     */
    private function cleanupUploadedFiles(array $paths, ?int $concertId): void
    {
        if ($paths === []) {
            return;
        }

        try {
            if (! Storage::disk(self::PUBLIC_DISK)->delete($paths)) {
                Log::critical('Concert image cleanup was incomplete', [
                    'concert_id' => $concertId,
                    'file_count' => count($paths),
                ]);
            }
        } catch (Throwable $exception) {
            Log::critical('Concert image cleanup failed', [
                'concert_id' => $concertId,
                'file_count' => count($paths),
                'exception_type' => get_class($exception),
            ]);
        }
    }

    /**
     * generateUniqueConcertCode()
     * สุ่มรหัสคอนเสิร์ตแบบ 6 หลักที่ไม่ซ้ำกับรายการเดิม (รวมถึงรายการที่ถูก Soft Delete)
     *
     * @return string รหัสคอนเสิร์ตที่ไม่ซ้ำในระบบ
     */
    private function generateUniqueConcertCode(): string
    {
        do {
            $numericPart = str_pad(
                (string) random_int(self::CONCERT_CODE_MIN, self::CONCERT_CODE_MAX),
                self::CONCERT_CODE_PAD_LENGTH,
                '0',
                STR_PAD_LEFT
            );
            $concertCode = self::CONCERT_CODE_PREFIX . $numericPart;
        } while (Concert::withTrashed()->where('concert_code', $concertCode)->exists());

        return $concertCode;
    }

    /**
     * resolveSaleSchedule($validatedData)
     * คำนวณสถานะเริ่มต้นและช่วงเวลาเปิด-ปิดจำหน่ายตั๋วตามโหมดที่ผู้จัดเลือก
     *
     * @param  array<string, mixed>  $validatedData  ข้อมูลจากฟอร์มสร้างคอนเสิร์ต
     * @return array{saleStartDatetime: mixed, saleEndDatetime: string, status: string} ข้อมูลช่วงเวลาและสถานะเริ่มต้น
     */
    private function resolveSaleSchedule(array $validatedData): array
    {
        $saleMode = (string) $validatedData['sale_mode'];

        $saleStartDatetime = match ($saleMode) {
            Concert::SALE_MODE_NOW => now(),
            Concert::SALE_MODE_SCHEDULED => $this->combineDateTime(
                (string) $validatedData['sale_start_date'],
                (string) $validatedData['sale_start_time']
            ),
            default => null,
        };

        $status = match ($saleMode) {
            Concert::SALE_MODE_NOW => Concert::STATUS_ON_SALE,
            Concert::SALE_MODE_SCHEDULED => Concert::STATUS_ON_SALE,
            default => Concert::STATUS_UNPUBLISHED,
        };

        return [
            'saleStartDatetime' => $saleStartDatetime,
            'saleEndDatetime' => $this->combineDateTime(
                (string) $validatedData['sale_end_date'],
                (string) $validatedData['sale_end_time']
            ),
            'status' => $status,
        ];
    }

    /**
     * combineDateTime($dateValue, $timeValue)
     * รวมวันที่และเวลาให้อยู่ในรูปแบบมาตรฐานฐานข้อมูล Y-m-d H:i:s
     *
     * @param  string  $dateValue  วันที่ในรูปแบบ Y-m-d
     * @param  string  $timeValue  เวลาในรูปแบบ H:i
     * @return string วันและเวลาในรูปแบบ Y-m-d H:i:s
     */
    private function combineDateTime(string $dateValue, string $timeValue): string
    {
        return "{$dateValue} {$timeValue}:00";
    }

    /**
     * sanitizeDescription($descriptionHtml)
     * กรองแท็กและแอตทริบิวต์ที่ไม่ปลอดภัยออกจากรายละเอียดคอนเสิร์ตที่รับจาก Rich Text Editor
     * ตัดแอตทริบิวต์ทุกตัวแล้วใส่กลับเฉพาะการจัดแนวและขนาดตัวอักษร (กฎเดียวกับ copySafeNode ใน rich-text-editor.js)
     *
     * @param  string  $descriptionHtml  เนื้อหารายละเอียดคอนเสิร์ตแบบ HTML
     * @return string เนื้อหา HTML ที่ผ่านการกรองความปลอดภัยแล้ว
     */
    private function sanitizeDescription(string $descriptionHtml): string
    {
        $strippedHtml = strip_tags($descriptionHtml, self::ALLOWED_DESCRIPTION_TAGS);
        // ปิดท้ายด้วย > หรือจบข้อความ เพื่อไม่ให้แท็กที่เปิดค้างไว้หลุดผ่าน
        $cleanedHtml = preg_replace_callback(
            '/<(\/?)([a-z][a-z0-9]*)([^>]*)(?:>|$)/i',
            fn (array $tagParts): string => $this->rebuildDescriptionTag($tagParts[1], strtolower($tagParts[2]), $tagParts[3]),
            $strippedHtml
        );

        return trim($cleanedHtml ?? strip_tags($descriptionHtml));
    }

    /**
     * rebuildDescriptionTag($closingSlash, $tagName, $attributes)
     * สร้างแท็กใหม่จากชื่อแท็กที่อนุญาต โดยเก็บเฉพาะ text-align ของ p/div และ font-size ของ span
     *
     * @param  string  $closingSlash  "/" เมื่อเป็นแท็กปิด หรือค่าว่างเมื่อเป็นแท็กเปิด
     * @param  string  $tagName  ชื่อแท็กตัวพิมพ์เล็ก
     * @param  string  $attributes  แอตทริบิวต์เดิมทั้งหมดของแท็ก
     * @return string แท็กที่ปลอดภัย หรือค่าว่างเมื่อเป็นแท็กที่ไม่อนุญาต
     */
    private function rebuildDescriptionTag(string $closingSlash, string $tagName, string $attributes): string
    {
        if (! str_contains(self::ALLOWED_DESCRIPTION_TAGS, "<{$tagName}>")) {
            return '';
        }

        $style = '';

        if ($closingSlash === '' && preg_match('/\bstyle\s*=\s*(["\'])(.*?)\1/is', $attributes, $styleParts) === 1) {
            if (
                in_array($tagName, ['p', 'div'], true)
                && preg_match('/\btext-align\s*:\s*(left|center|right|justify)\b/i', $styleParts[2], $alignParts) === 1
            ) {
                $style = ' style="text-align: '.strtolower($alignParts[1]).';"';
            } elseif (
                $tagName === 'span'
                && preg_match('/\bfont-size\s*:\s*(\d{1,3})(?:\.\d+)?px/i', $styleParts[2], $sizeParts) === 1
                && (int) $sizeParts[1] >= self::MIN_DESCRIPTION_FONT_SIZE_PX
                && (int) $sizeParts[1] <= self::MAX_DESCRIPTION_FONT_SIZE_PX
            ) {
                $style = ' style="font-size: '.(int) $sizeParts[1].'px;"';
            }
        }

        return "<{$closingSlash}{$tagName}{$style}>";
    }

    /**
     * normalizeOptionalText($textValue)
     * ตัดช่องว่างส่วนเกินของข้อความช่องทางติดต่อ และแปลงค่าว่างให้เป็น null
     *
     * @param  mixed  $textValue  ข้อความที่ต้องการจัดรูปแบบ
     * @return string|null ข้อความที่ตัดช่องว่างแล้ว หรือ null เมื่อว่าง
     */
    private function normalizeOptionalText(mixed $textValue): ?string
    {
        $trimmedText = trim((string) ($textValue ?? ''));

        return $trimmedText === '' ? null : $trimmedText;
    }

    /**
     * createConcertZones($concert, $zones)
     * บันทึกโซนทั้งหมดของคอนเสิร์ต พร้อมสร้างคลังโซนยืนหรือรายการที่นั่งสำหรับโซนนั่ง
     *
     * @param  Concert  $concert  คอนเสิร์ตที่สร้างใหม่
     * @param  array<int, array<string, mixed>>  $zones  รายการโซนที่ผ่านการตรวจสอบแล้ว
     * @return void ไม่มีค่าส่งกลับ
     */
    private function createConcertZones(Concert $concert, array $zones): void
    {
        foreach ($zones as $zoneData) {
            $zone = Zone::query()->create([
                'z_concert_id' => $concert->c_id,
                'name' => $zoneData['name'],
                'zone_type' => $zoneData['zone_type'],
                'pattern_type' => $zoneData['pattern_type'],
                'prefix' => $zoneData['prefix'],
                'price' => $zoneData['price'],
                'capacity' => $zoneData['capacity'],
                'total_rows' => $zoneData['total_rows'],
                'seats_per_row' => $zoneData['seats_per_row'],
                'seat_number_start' => $zoneData['seat_number_start'] ?? self::DEFAULT_SEAT_NUMBER_START,
                'row_alphabet_start' => $zoneData['row_alphabet_start'] ?? self::DEFAULT_ROW_ALPHABET_START,
                'color' => $zoneData['color'],
                'custom_items' => $zoneData['custom_items'] ?? [],
            ]);

            if ($zone->isStanding()) {
                $this->createStandingInventory($zone);
                continue;
            }

            $this->createZoneSeats($zone, $zoneData['matrix_rows'] ?? []);
        }
    }

    /**
     * createStandingInventory($zone)
     * สร้างแถวตัวนับคลังตั๋วเริ่มต้นสำหรับโซนยืน
     *
     * @param  Zone  $zone  โซนยืนที่สร้างใหม่
     * @return void ไม่มีค่าส่งกลับ
     */
    private function createStandingInventory(Zone $zone): void
    {
        ZoneInventory::query()->create([
            'zi_zone_id' => $zone->z_id,
            'held' => 0,
            'sold' => 0,
        ]);
    }

    /**
     * createZoneSeats($zone, $matrixRows)
     * สร้างแถวที่นั่งทั้งหมดของโซนนั่งแบบแบ่งชุดบันทึกเพื่อลดภาระฐานข้อมูล
     *
     * @param  Zone  $zone  โซนนั่งที่สร้างใหม่
     * @param  array<int, array<string, mixed>>  $matrixRows  ข้อมูลผังที่นั่งแยกตามแถว
     * @return void ไม่มีค่าส่งกลับ
     */
    private function createZoneSeats(Zone $zone, array $matrixRows): void
    {
        $seatRecords = [];

        foreach ($matrixRows as $matrixRow) {
            $seats = $matrixRow['seats'] ?? [];

            foreach ($seats as $seat) {
                $seatRecords[] = [
                    's_zone_id' => $zone->z_id,
                    'row' => $matrixRow['row'],
                    'number' => $seat['number'],
                    'seat_booking_status' => Seat::STATUS_AVAILABLE,
                    'seat_status' => ($seat['status'] ?? Seat::SEAT_AVAILABLE) === Seat::SEAT_UNAVAILABLE
                        ? Seat::SEAT_UNAVAILABLE
                        : Seat::SEAT_AVAILABLE,
                ];
            }
        }

        foreach (array_chunk($seatRecords, self::SEAT_INSERT_CHUNK_SIZE) as $seatChunk) {
            Seat::query()->insert($seatChunk);
        }
    }
}
