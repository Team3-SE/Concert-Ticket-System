{{--
* step-info.blade.php
ส่วนกรอกข้อมูลพื้นฐานคอนเสิร์ต ช่องทางติดต่อ รายละเอียด และโปสเตอร์ (ขั้นที่ 1)
* @Author 67160298 พิชัย ทองพงษ์พันธ์
* @Create Date 04/12/2569
* @Update Date 10/12/2569 67160298 พิชัย ทองพงษ์พันธ์
--}}
@php
    $eventDate = old('event_date', $concert?->event_datetime?->format('Y-m-d') ?? '');
    $eventTime = old('event_time', $concert?->event_datetime?->format('H:i') ?? '');
@endphp
<div class="bo-card concert-info-card">
    <div class="bo-grid bo-grid--1">
        <div class="bo-field">
            <label for="concert_name" class="bo-label">
                ชื่อคอนเสิร์ต <span class="bo-required">*</span>
            </label>
            <input type="text" id="concert_name" name="name" maxlength="255"
                class="bo-input @error('name') is-invalid @enderror" value="{{ old('name', $concert->name ?? '') }}"
                placeholder="กรุณาระบุชื่อคอนเสิร์ต" required>

            @error('name')
                <span class="bo-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="bo-field">
            <label for="concert_artist" class="bo-label">
                ชื่อศิลปิน <span class="bo-required">*</span>
            </label>
            <input type="text" id="concert_artist" name="artist" maxlength="255"
                class="bo-input @error('artist') is-invalid @enderror"
                value="{{ old('artist', $concert->artist ?? '') }}" placeholder="กรุณาระบุชื่อศิลปินหรือวงดนตรี"
                required>

            @error('artist')
                <span class="bo-error">{{ $message }}</span>
            @enderror
        </div>
    </div>

    <div class="bo-grid bo-grid--2">
        <div class="bo-field">
            <label for="event_date" class="bo-label">
                วันที่จัดงาน <span class="bo-required">*</span>
            </label>
            @include('partials.backoffice.date-picker', [
                'id' => 'event_date',
                'name' => 'event_date',
                'value' => $eventDate,
                'placeholder' => 'ระบุวันที่จัดงาน',
                'errorKey' => 'event_date',
                'required' => true,
            ])
            @error('event_date')
                <span class="bo-error">{{ $message }}</span>
            @enderror
        </div>

        <div class="bo-field">
            <label for="event_time" class="bo-label">
                เวลาเริ่มแสดง <span class="bo-required">*</span>
            </label>
            @include('partials.backoffice.time-picker', [
                'id' => 'event_time',
                'name' => 'event_time',
                'value' => $eventTime,
                'placeholder' => 'ระบุเวลาเริ่มแสดง',
                'errorKey' => 'event_time',
                'required' => true,
            ])
            @error('event_time')
                <span class="bo-error">{{ $message }}</span>
            @enderror
        </div>

    </div>

    <div class="bo-field">
        <label for="concert_venue" class="bo-label">
            สถานที่จัดแสดง <span class="bo-required">*</span>
        </label>
        <input type="text" id="concert_venue" name="venue" maxlength="500"
            class="bo-input @error('venue') is-invalid @enderror" value="{{ old('venue', $concert->venue ?? '') }}"
            placeholder="กรุณาระบุสถานที่จัดแสดง" required>

        @error('venue')
            <span class="bo-error">{{ $message }}</span>
        @enderror
    </div>

    <section class="concert-info-section">
        <h2 class="bo-card__title">ช่องทางการติดต่อ <span class="bo-required">*</span></h2>
        <p class="bo-help">กรุณาระบุช่องทางการติดต่ออย่างน้อย 1 ช่องทาง</p>

        <div class="bo-grid bo-grid--2" data-contact-group>
            <div class="bo-field">
                <label for="contact_phone" class="bo-label">หมายเลขโทรศัพท์</label>
                <input type="text" id="contact_phone" name="phone"
                    class="bo-input @error('phone') is-invalid @enderror"
                    value="{{ old('phone', $concert->phone ?? '') }}" placeholder="เช่น 0812345678">
                @error('phone')
                    <span class="bo-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="bo-field">
                <label for="contact_line" class="bo-label">Line</label>
                <input type="text" id="contact_line" name="line"
                    class="bo-input @error('line') is-invalid @enderror"
                    value="{{ old('line', $concert->line ?? '') }}" placeholder="เช่น @concertline">
                @error('line')
                    <span class="bo-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="bo-field">
                <label for="contact_facebook" class="bo-label">Facebook</label>
                <input type="text" id="contact_facebook" name="facebook"
                    class="bo-input @error('facebook') is-invalid @enderror"
                    value="{{ old('facebook', $concert->facebook ?? '') }}" placeholder="ชื่อเพจหรือลิงก์ Facebook">
                @error('facebook')
                    <span class="bo-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="bo-field">
                <label for="contact_email" class="bo-label">Email</label>
                <input type="email" id="contact_email" name="email"
                    class="bo-input @error('email') is-invalid @enderror"
                    value="{{ old('email', $concert->email ?? '') }}" placeholder="name@example.com">
                @error('email')
                    <span class="bo-error">{{ $message }}</span>
                @enderror
            </div>
        </div>
        <span class="bo-error" data-contact-error hidden>กรุณากรอกช่องทางติดต่ออย่างน้อย 1 ช่องทาง</span>
    </section>

    <section class="concert-info-section">
        <h2 class="bo-card__title">รายละเอียดคอนเสิร์ต <span class="bo-required">*</span></h2>
        @include('partials.backoffice.rich-text-editor', [
            'name' => 'description',
            'id' => 'concert_description',
            'value' => old('description', $concert->description ?? ''),
            'minFontSize' => 12,
            'maxFontSize' => 32,
        ])
        <span class="bo-error" data-description-error hidden>กรุณากรอกรายละเอียดคอนเสิร์ต</span>
        @error('description')
            <span class="bo-error">{{ $message }}</span>
        @enderror
    </section>

    <section class="concert-info-section">
        <h2 class="bo-card__title">รูปภาพโปสเตอร์คอนเสิร์ต <span class="bo-required">*</span></h2>
        @include('partials.backoffice.image-dropzone', [
            'name' => 'poster',
            'id' => 'concert_poster',
            'accept' => '.jpg,.jpeg,.png,image/jpeg,image/png',
            'maxSizeMb' => config('concert.poster.max_size_mb', 5),
            'minWidth' => config('concert.poster.min_width', 500),
            'minHeight' => config('concert.poster.min_height', 750),
            'ratioLabel' => config('concert.poster.ratio_label', '2:3'),
            'currentUrl' => $concert?->poster_path
                ? \Illuminate\Support\Facades\Storage::url($concert->poster_path)
                : null,
            'required' => ($mode ?? 'create') === 'create',
        ])
        @error('poster')
            <span class="bo-error">{{ $message }}</span>
        @enderror
    </section>
</div>
