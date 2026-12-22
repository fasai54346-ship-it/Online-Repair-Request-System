# ระบบแจ้งซ่อมออนไลน์ (Repair System) — PHP + Supabase

ระบบแจ้งซ่อมอุปกรณ์สำหรับสถานศึกษา/หน่วยงาน มี 3 บทบาท ได้แก่ **ผู้ใช้งาน**, **ช่างซ่อม** และ **ผู้ดูแลระบบ** พร้อมระบบแชท
ใช้ **PHP 8.x** เป็นเว็บแอป, **Supabase (PostgreSQL)** เป็นฐานข้อมูล และ **Supabase Storage** เก็บรูปภาพ

## ความสามารถของระบบ

| บทบาท | ทำอะไรได้ |
|---|---|
| ผู้ใช้งาน | สมัครสมาชิก, แจ้งซ่อมพร้อมแนบรูป, ติดตามสถานะด้วยรหัสงาน, ดูประวัติ, แชทกับช่าง/แอดมิน, แก้ไขโปรไฟล์ |
| ช่างซ่อม | ดูงานที่ได้รับมอบหมาย, เริ่มซ่อม, บันทึกผลซ่อม (รายละเอียด อะไหล่ ค่าใช้จ่าย รูปหลังซ่อม) |
| ผู้ดูแลระบบ | แดชบอร์ด, จัดการงานแจ้งซ่อมและเปลี่ยนสถานะ, มอบหมายช่าง + นัดหมาย (สร้างห้องแชทงานให้อัตโนมัติ), จัดการผู้ใช้, รีเซ็ตรหัสผ่าน, รายงานตามช่วงวันที่ |

## โครงสร้างโปรเจกต์

```
.
├── admin/ technician/ user/ chat/   หน้าเว็บแต่ละบทบาท
├── login.php register.php profile.php logout.php index.php
├── db.php                            เชื่อมต่อ Supabase (PostgreSQL) + เปิดระบบ CSRF
├── includes/                         env.php (อ่านค่าตั้งค่า), storage.php (อัปโหลดรูป), csrf.php
├── supabase/schema.sql               สร้างตารางทั้งหมด + RLS + Storage bucket
├── scripts/create_admin.php          สร้างบัญชีแอดมิน/ช่างจากบรรทัดคำสั่ง
├── tests/smoke_test.php              ทดสอบการทำงานทั้งระบบ (64 รายการ)
├── Dockerfile  docker/  render.yaml  สำหรับ Deploy
└── .github/workflows/ci.yml          ตรวจโค้ดและรันทดสอบอัตโนมัติบน GitHub
```

---

## 1) ตั้งค่า Supabase

1. สมัครและสร้างโปรเจกต์ที่ <https://supabase.com> (จดรหัสผ่านฐานข้อมูลที่ตั้งไว้)
2. ไปที่ **SQL Editor → New query** วางเนื้อหาไฟล์ `supabase/schema.sql` ทั้งหมด แล้วกด **Run**
   (สร้าง 9 ตาราง, ประเภทอุปกรณ์เริ่มต้น, เปิด RLS และสร้าง bucket `repair-images`; รันซ้ำได้ปลอดภัย)
3. กดปุ่ม **Connect** ด้านบนของ Dashboard เลือก **Session pooler** แล้วคัดลอก Connection string
   หน้าตาแบบนี้ (ให้คัดลอกจากหน้าจอของคุณ เพราะ host ของแต่ละโปรเจกต์ไม่เหมือนกัน):

   ```
   postgresql://postgres.<PROJECT-REF>:<รหัสผ่าน>@aws-0-<region>.pooler.supabase.com:5432/postgres
   ```

   > ทำไมใช้ Session pooler: การเชื่อมต่อตรง (`db.xxx.supabase.co`) รองรับ IPv6 เท่านั้นบนแพ็กเกจฟรี
   > ส่วน Session pooler รองรับ IPv4 และรองรับ prepared statements ซึ่ง PDO ใช้อยู่
   > ถ้ารหัสผ่านมีอักขระพิเศษ เช่น `@ : / ? # %` ต้องแปลงเป็น URL-encoded (เช่น `@` → `%40`)
4. ไปที่ **Project Settings → API** คัดลอก **Project URL** และ **Secret key** (`sb_secret_...`)
   หรือ `service_role` key (แบบเดิม) เพื่อใช้อัปโหลดรูป
   **Secret key ใช้ได้ฝั่งเซิร์ฟเวอร์เท่านั้น ห้ามใส่ในหน้าเว็บหรืออัปโหลดขึ้น GitHub**

## 2) รันในเครื่อง (ทดสอบ)

ต้องมี PHP 8.1+ พร้อมส่วนเสริม `pdo_pgsql`, `curl`, `mbstring`, `fileinfo`

```bash
cp .env.example .env          # แล้วแก้ค่า DATABASE_URL, SUPABASE_URL, SUPABASE_SECRET_KEY
php scripts/create_admin.php "ผู้ดูแลระบบ" 0812345678 "รหัสผ่านอย่างน้อย8ตัว" admin
php -S localhost:8000
```

เปิด <http://localhost:8000> แล้วเข้าสู่ระบบด้วยเบอร์โทรและรหัสผ่านที่สร้างไว้
สร้างบัญชีช่างได้ด้วยคำสั่งเดียวกัน โดยเปลี่ยนท้ายเป็น `technician`
(หรือให้ช่างสมัครเองแล้วแอดมินเปลี่ยน role ในตาราง `users`)

> ถ้าไม่ตั้งค่า `SUPABASE_URL` / `SUPABASE_SECRET_KEY` ระบบจะเก็บรูปในโฟลเดอร์ `uploads/` ของเครื่องแทน (เหมาะกับทดสอบเท่านั้น)

## 3) Deploy ขึ้นอินเทอร์เน็ต

Supabase เป็นฐานข้อมูล/ที่เก็บไฟล์ ไม่ได้รันโค้ด PHP ให้ จึงต้องมีที่โฮสต์เว็บ PHP แยกต่างหาก ตัวอย่างด้านล่างใช้ **Render** (Docker):

1. อัปโหลดโปรเจกต์ขึ้น GitHub (ดูหัวข้อ 4)
2. Render → **New → Blueprint** (หรือ **Web Service**) เลือก repo นี้ ระบบจะใช้ `Dockerfile` / `render.yaml`
3. ตั้ง Environment Variables: `DATABASE_URL`, `SUPABASE_URL`, `SUPABASE_SECRET_KEY`
   (`SUPABASE_BUCKET`, `DB_SSLMODE`, `SESSION_COOKIE_SECURE` ตั้งไว้ใน `render.yaml` แล้ว)
4. สร้างบัญชีแอดมินครั้งแรก: Render → Shell (หรือรันในเครื่องโดยตั้ง `DATABASE_URL` เดียวกัน)
   `php scripts/create_admin.php "ผู้ดูแลระบบ" 0812345678 "รหัสผ่าน" admin`

ใช้โฮสต์อื่นได้เช่นกัน (VPS, Railway, Fly.io, โฮสติ้ง PHP ทั่วไปที่มี `pdo_pgsql`) — ตั้งค่า Environment Variables แบบเดียวกัน

> หมายเหตุ: แพ็กเกจฟรีของผู้ให้บริการโฮสต์บางแห่งจะหยุดเว็บเมื่อไม่มีผู้ใช้ชั่วคราว และระบบไฟล์ไม่ถาวร
> จึงใช้ Supabase Storage เก็บรูปเพื่อไม่ให้รูปหายเมื่อ Deploy ใหม่

## 4) อัปโหลดขึ้น GitHub

สร้าง repository ว่างบน GitHub ก่อน (ไม่ต้องติ๊กเพิ่ม README/.gitignore) แล้วรันในโฟลเดอร์โปรเจกต์:

```bash
git init
git add .
git commit -m "Initial commit: repair system on Supabase"
git branch -M main
git remote add origin https://github.com/<ชื่อผู้ใช้>/<ชื่อ-repo>.git
git push -u origin main
```

ก่อน `git add` ให้ตรวจว่า **ไม่มีไฟล์ `.env`** อยู่ในรายการ (`git status`) — `.gitignore` กันไว้ให้แล้ว
ถ้าเผลอส่ง key ขึ้น GitHub ให้ **สร้าง key / เปลี่ยนรหัสผ่านฐานข้อมูลใหม่ที่ Supabase ทันที**

## 5) ทดสอบอัตโนมัติ

```bash
export DATABASE_URL=...        # ฐานข้อมูลที่รัน schema.sql แล้ว (ควรเป็นฐานข้อมูลทดสอบ ไม่ใช่ของจริง)
php -S 127.0.0.1:8080 &
BASE_URL=http://127.0.0.1:8080 php tests/smoke_test.php
```

สคริปต์จะสร้างผู้ใช้/แอดมิน/ช่างชั่วคราว แล้วจำลองการใช้งานจริงตั้งแต่สมัคร → แจ้งซ่อม → มอบหมายช่าง → ซ่อมเสร็จ → แชท → โปรไฟล์ → ตรวจสิทธิ์ และลบข้อมูลทดสอบเมื่อจบ
GitHub Actions (`.github/workflows/ci.yml`) รันชุดทดสอบนี้ให้อัตโนมัติทุกครั้งที่ push

---

## สิ่งที่เปลี่ยนจากระบบเดิม (MySQL → Supabase)

**ฐานข้อมูล**
- `db.php` เปลี่ยนจาก MySQL เป็น PostgreSQL (PDO `pgsql`) อ่านค่าจาก Environment Variables แทนการเขียนรหัสผ่านไว้ในโค้ด
- เพิ่ม `supabase/schema.sql` (ระบบเดิมไม่มีไฟล์สร้างตาราง) พร้อม foreign key, ข้อจำกัดค่า (status/role), index และเปิด RLS
- ปรับ SQL เฉพาะของ MySQL: `GROUP_CONCAT` → `string_agg`, `INSERT IGNORE` → `ON CONFLICT DO NOTHING`, `LIKE` → `ILIKE`, `NOW()` → เวลาไทย
- ผลซ่อม (`repair_results`) 1 งานมี 1 ผล หากแอดมินเปิดงานซ่อมซ้ำ ช่างบันทึกใหม่จะอัปเดตผลเดิมแทนการเพิ่มซ้ำ

**รูปภาพ** — อัปโหลดไป Supabase Storage (bucket `repair-images`) และเก็บ URL ในฐานข้อมูล รูปเดิมแบบพาธในเครื่อง (`uploads/...`) ยังแสดงได้

**ความปลอดภัยที่เพิ่ม**
- ป้องกัน CSRF ทุกฟอร์ม POST (เดิมมีเฉพาะบางหน้า)
- สร้าง Session ID ใหม่หลังเข้าสู่ระบบ (กัน session fixation)
- ไม่แสดงข้อความ error ของฐานข้อมูลให้ผู้ใช้เห็น (บันทึกลง log แทน)
- ลบ `test_db.php` และ `test_logout.php` ออก, ปิดการเข้าถึง `includes/`, `scripts/`, `supabase/`, `.env` ผ่าน Apache
- เปิด RLS ทุกตาราง ไม่ให้เรียกข้อมูลผ่าน Supabase Data API ด้วย anon key ได้
- ไม่นำรูปที่ผู้ใช้เคยอัปโหลดในไฟล์ zip เดิมมารวมใน repo (เป็นข้อมูลส่วนบุคคล)

**แก้บั๊ก** — `user/track.php` เดิมเรียกคอลัมน์ `et.name` ซึ่งไม่มีอยู่ (ที่ถูกต้องคือ `type_name`) ทำให้หน้าติดตามสถานะ error

## หากมีข้อมูลเดิมใน MySQL

ไฟล์ที่ได้รับไม่มีข้อมูลเดิมจึงไม่ได้ย้ายข้อมูลให้ หากต้องการย้าย ให้ export แต่ละตารางเป็น CSV แล้ว import ผ่าน Supabase **Table Editor → Import data from CSV**
(เรียงลำดับ: `users`, `equipment_types`, `repairs`, `assignments`, `repair_status_history`, `repair_results`, `chat_rooms`, `chat_room_members`, `chat_messages`)
จากนั้นรันคำสั่งนี้ทีละตารางเพื่อให้เลข id ถัดไปไม่ชนกับข้อมูลที่นำเข้า:

```sql
select setval(pg_get_serial_sequence('public.users', 'id'), coalesce(max(id), 1)) from public.users;
-- ทำซ้ำกับตารางอื่นที่มีคอลัมน์ id
```

## แก้ปัญหาที่พบบ่อย

| อาการ | วิธีแก้ |
|---|---|
| "เชื่อมต่อฐานข้อมูลไม่สำเร็จ" | ตั้ง `APP_DEBUG=true` ชั่วคราวเพื่อดูสาเหตุ ตรวจ `DATABASE_URL` ว่าเป็น Session pooler (พอร์ต 5432, user เป็น `postgres.<PROJECT-REF>`) และรหัสผ่านถูกต้อง/URL-encoded |
| `could not translate host name` หรือเชื่อมต่อไม่ได้จากโฮสต์ | อย่าใช้ `db.xxx.supabase.co` (IPv6) ให้ใช้ host ของ pooler |
| `prepared statement ... does not exist` | คุณใช้ Transaction pooler (พอร์ต 6543) ให้ตั้ง `DB_EMULATE_PREPARES=true` หรือเปลี่ยนไปใช้ Session pooler |
| อัปโหลดรูปแล้วขึ้น "ไม่สามารถอัปโหลดรูปภาพได้" | ตรวจ `SUPABASE_URL`, `SUPABASE_SECRET_KEY` และว่า bucket `repair-images` ถูกสร้างแล้ว (ดู log ของเซิร์ฟเวอร์) |
| ฟอร์มขึ้น "เซสชันหมดอายุหรือคำขอไม่ถูกต้อง" | เปิดหน้าฟอร์มใหม่แล้วส่งอีกครั้ง (โทเค็น CSRF ผูกกับ Session) |
| รูปไม่แสดง | bucket ต้องเป็น public (ตั้งไว้ใน `schema.sql`) |

## ข้อจำกัดที่ควรทราบ

- ยังไม่มีการจำกัดจำนวนครั้งที่ล็อกอินผิด (rate limiting) และไม่มีระบบ "ลืมรหัสผ่านทางอีเมล" — ผู้ใช้ติดต่อแอดมินให้รีเซ็ตรหัสผ่านที่หน้า `admin/reset_password.php`
- แชทใช้การดึงข้อมูลเป็นระยะ (polling) ไม่ใช่ WebSocket
