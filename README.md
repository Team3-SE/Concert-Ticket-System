# Concert Ticket System

ระบบจองตั๋วคอนเสิร์ต — Team 3, Software Engineering, Burapha University

**Stack:** Laravel (PHP 8.2) · MySQL 8 · Redis 7 · NGINX · Docker

---

## สำหรับเพื่อนที่เพิ่งโคลน repo มา — ทำตามขั้นตอนนี้

### สิ่งที่ต้องติดตั้งก่อน

| ซอฟต์แวร์ | เวอร์ชันแนะนำ | ลิงก์ |
|---|---|---|
| Docker Desktop | 4.x ขึ้นไป | https://www.docker.com/products/docker-desktop |
| Git | ล่าสุด | https://git-scm.com |

> ไม่ต้องติดตั้ง PHP, Composer, MySQL, Redis บนเครื่อง — Docker จัดการให้ทั้งหมด

---

### ขั้นตอน Setup (ทำครั้งแรกครั้งเดียว)


**1. Copy ไฟล์ environment**
```bash
cp .env.example .env
หรือเปลี่ยนไฟล์ชื่อ .env.example เป็น .env
```

**2. รัน Docker**
```bash
docker-compose up -d
```
> รอซักครู่ให้ MySQL และ Redis ขึ้นก่อน (healthcheck จะดูแลให้อัตโนมัติ)
>
> container `concert_node` จะ build CSS/JS ให้อัตโนมัติ (ครั้งแรกใช้เวลา 1–2 นาที) แล้วหยุดเอง
> ถ้าเปิดเว็บแล้วเจอ **"Vite manifest not found"** แปลว่ายัง build ไม่เสร็จ รอแล้ว refresh ใหม่ (ดูความคืบหน้า: `docker-compose logs -f node`)

**3. ติดตั้ง PHP dependencies**
```bash
docker exec concert_app composer install
```

**4. Generate App Key**
```bash
docker exec concert_app php artisan key:generate
```

**5. Run Migrations + Seeders**
```bash
docker exec concert_app php artisan migrate --seed
```

**6. Fix storage permissions**
```bash
docker exec concert_app php artisan storage:link
docker exec concert_app chmod -R 775 storage bootstrap/cache
```
http://localhost:8080
**เสร็จแล้ว!** เปิดเบราว์เซอร์ไปที่ 
**สำหรับคนทำmodel** เปิดเบราว์เซอร์ไปที่ http://localhost:8080/dev/models
---
### (ด้านล่างลงไปเป็นข้อมูลเพิ่มเติม ไม่เกี่ยวกับsetup ไปโค้ดกันได้เลยจ่ะ)






### คำสั่งที่ใช้บ่อย

| สิ่งที่อยากทำ | คำสั่ง |
|---|---|
| เริ่ม containers | `docker-compose up -d` |
| หยุด containers | `docker-compose down` |
| ดู logs ทั้งหมด | `docker-compose logs -f` |
| ดู logs เฉพาะ app | `docker-compose logs -f app` |
| รัน artisan command | `docker exec concert_app php artisan <command>` |
| รัน migration ใหม่ | `docker exec concert_app php artisan migrate` |
| รัน Queue worker | `docker exec concert_app php artisan queue:work --queue=default` |
| เข้า shell container | `docker exec -it concert_app bash` |
| เข้า MySQL | `docker exec -it concert_db mysql -u concert_user -p concert_db` |
| เข้า Redis CLI | `docker exec -it concert_redis redis-cli` |
| Rebuild image (หลังแก้ Dockerfile) | `docker-compose up -d --build` |
| Build CSS/JS ใหม่ (หลังแก้ไฟล์ใน `resources/css`, `resources/js`) | `docker-compose run --rm node npm run build` |
| ดูผล build CSS/JS | `docker-compose logs node` |

---

### Real-time (ที่นั่งว่าง / สีส้ม "กำลังทำรายการ" / ตัวเลขหน้าผู้จัด)

ใช้ Laravel Reverb (WebSocket) ผ่านพอร์ตเดียวกับเว็บ (nginx ส่ง `/app/` ไปที่ container `reverb`) ถ้าไม่เปิดใช้ หน้าเว็บจะดึงข้อมูลซ้ำทุก 5 วินาทีแทน ระบบจองและชำระเงินทำงานปกติทั้งสองแบบ

เปิดใช้ (ทำครั้งเดียว):

1. `docker exec concert_app composer require laravel/reverb` แล้ว commit `composer.json` และ `composer.lock`
2. `docker-compose run --rm node npm install` แล้ว commit `package-lock.json` จากนั้น `docker-compose run --rm node npm run build`
3. ใน `.env` ตั้ง `BROADCAST_CONNECTION=reverb` และค่า `REVERB_*` (ดู `.env.example`)
4. `docker-compose up -d --build` (จะมี container `concert_reverb` เพิ่ม) แล้ว `docker exec concert_app php artisan config:clear`

ที่นั่งและบัตรยืนที่รอชำระเงินถูกล็อกไว้ใน Redis (key `concert:hold:*`) นาน 10 นาทีตั้งแต่กดจอง (เท่ากับเวลาชำระเงิน) ปิดหน้าชำระเงินก่อนกดชำระเงินล็อกจะเหลือ 10 วินาที ถ้าหน้าเว็บส่งสัญญาณปิดไม่ทัน (เช่น เน็ตหลุด) หรือกดชำระเงินแล้ว ล็อกจะอยู่จนครบ 10 นาที ส่วน scheduler ตรวจทุก 5 วินาทีเพื่อยกเลิกการจองที่หมดเวลาหรือถูกทิ้งและส่ง Real-time ให้ผังที่นั่งกลับเป็นสีว่าง ต้องมี process `php artisan schedule:work` รันอยู่ (บนเซิร์ฟเวอร์คือ container `concert_scheduler`) และ Redis ต้องตั้ง `maxmemory-policy noeviction` (อยู่ใน `docker/redis/redis.conf` แล้ว)

---

### Port ที่ใช้งาน

| Service | Port (host) |
|---|---|
| Web (NGINX) | http://localhost:**8080** |
| MySQL | localhost:**3306** |
| Redis | localhost:**6379** |

> ถ้า port ชนกับของในเครื่อง แก้ได้ใน `.env` ที่ตัวแปร `NGINX_PORT`, `DB_PORT`, `REDIS_PORT`

---

### โครงสร้าง Docker

```
docker/
├── nginx/
│   └── default.conf    ← NGINX config (reverse proxy ไป PHP-FPM)
├── php/
│   ├── Dockerfile       ← PHP 8.2-FPM + extensions ที่ Laravel ต้องการ
│   └── php.ini          ← PHP settings (memory, upload size, opcache)
└── redis/
    └── redis.conf       ← Redis settings (AOF persistence, max memory)
```

---

### การแก้ปัญหาเบื้องต้น

**Q: `docker-compose up` แล้ว error port already in use**
```bash
# หา process ที่ใช้ port นั้น แล้วปิด หรือแก้ port ใน .env
```

**Q: `composer install` ช้ามาก**
> ปกติในครั้งแรก ครั้งถัดไปจะเร็วขึ้นเพราะ cache

**Q: `php artisan migrate` error ต่อ DB ไม่ได้**
```bash
# รอให้ container db healthy ก่อน (ประมาณ 30 วิหลัง docker-compose up)
docker-compose ps   # ดูว่า db status เป็น healthy หรือยัง
```

**Q: แก้ CSS/JS แล้วหน้าเว็บไม่เปลี่ยน**
> CSS/JS เขียนใน `resources/css`, `resources/js` แล้ว Vite build ไปไว้ที่ `public/build` — ต้องสั่ง build ใหม่หลังแก้
```bash
docker-compose run --rm node npm run build
```
> ถ้าในเครื่องมี Node.js ใช้ `npm install` ครั้งแรก แล้ว `npm run dev` ระหว่างแก้ได้ (แก้แล้วหน้าเว็บอัปเดตเอง ปิดด้วย Ctrl+C)
> รายละเอียดว่า CSS ไฟล์ไหนใช้กับหน้าไหน ดู `resources/css/README.md`

**Q: แก้โค้ดแล้วไม่เห็นการเปลี่ยนแปลง**
```bash
docker exec concert_app php artisan config:clear
docker exec concert_app php artisan cache:clear
docker exec concert_app php artisan view:clear
```

---

### การเขียนโค้ดและทดสอบ (Development Workflow)

**Q: ถ้าเขียนฟังก์ชันใหม่เพิ่ม หรือแก้ไฟล์ PHP ต้องรัน `docker-compose build` ใหม่ไหม?**
> **ตอบ: ไม่ต้องครับ!** 🎉
> 
> โฟลเดอร์โปรเจกต์ของคุณ (`concert-ticket-system`) ถูก Map (Volume) เข้าไปใน Docker Container โดยตรง 
> ดังนั้น **"เมื่อคุณ Save ไฟล์ใน VS Code โค้ดใน Docker จะอัปเดตตามทันที"** คุณสามารถสลับไปกด Refresh หน้าเว็บเพื่อดูผลลัพธ์ หรือรันเทสต์ผ่าน Model Tester ได้เลย
>
> **กรณีเดียวที่ต้องสั่ง Rebuild (`docker-compose build`) คือ:**
> 1. มีการแก้ไขไฟล์ `Dockerfile` (เช่น ต้องการลง PHP Extension เพิ่ม)
> 2. มีการแก้ไขไฟล์ `docker-compose.yml` (เช่น เพิ่ม/เปลี่ยน Service ใหม่)
>
> **กรณีที่แก้โค้ดแล้วหา Class ไม่เจอ (Class not found):**
> หากคุณสร้างไฟล์ Model/Controller ใหม่ แล้วระบบมองไม่เห็น ให้รันคำสั่งอัปเดต Autoload:
> ```bash
> docker exec concert_app composer dump-autoload
> ```

> ❌ ห้าม commit `.env` เด็ดขาด — `.env` อยู่ใน `.gitignore` แล้ว
