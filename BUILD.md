# Build CSS (Tailwind)

หน้าเว็บใช้ไฟล์ CSS ที่ build ไว้แล้วใน `public/css/` (ไม่ได้สร้าง CSS ในเบราว์เซอร์อีกต่อไป)

| ไฟล์ | ใช้กับ | config |
|---|---|---|
| `public/css/app.css` | ทุกหน้าที่ใช้ `layouts/app.blade.php` | `tailwind.config.js` |
| `public/css/login.css` | หน้า Login | `tailwind.login.config.js` |
| `public/css/print.css` | หน้าพิมพ์รายงาน / PDF | `tailwind.print.config.js` |

## เมื่อไหร่ต้อง build ใหม่

ทุกครั้งที่ **เพิ่มหรือเปลี่ยน class ของ Tailwind** ในไฟล์ `resources/views/**` หรือ `app/**`
(ถ้าไม่ build ใหม่ class ที่เพิ่งเพิ่มจะไม่มีผล)

```bash
npm install        # ครั้งแรกครั้งเดียว (ต้องมี Node.js)
npm run build:css  # สร้าง public/css/*.css ใหม่
```

จากนั้น commit ไฟล์ใน `public/css/` ไปพร้อมกับ view ที่แก้
เซิร์ฟเวอร์จริงไม่ต้องมี Node.js: แค่ `git pull` ก็ได้ไฟล์ CSS ที่ build แล้ว
ลิงก์ CSS มี `?v=<เวลาแก้ไขไฟล์>` ต่อท้ายอัตโนมัติ ผู้ใช้จึงได้ไฟล์ใหม่ทันทีแม้ browser จะ cache ไว้ 1 เดือน

## ข้อควรระวัง

- **อย่าต่อชื่อ class ด้วยตัวแปร** เช่น `'bg-' + color + '-500'` หรือ `"text-{$color}-600"`
  ตัว build จะหา class นั้นไม่เจอ ให้เขียนชื่อเต็ม เช่น `color === 'red' ? 'bg-red-500' : 'bg-green-500'`
- **อย่าใส่ class ที่กำหนดค่าเดียวกันซ้ำบน element เดียว** เช่น `class="text-slate-700"` กับ
  `:class="{ 'text-emerald-700': selected }"` ตัวไหนชนะขึ้นกับลำดับในไฟล์ CSS (เดาไม่ได้)
  ถ้าต้องการให้ค่าจาก `:class` ชนะ ให้ใส่ `!` นำหน้า เช่น `'!text-emerald-700'`, `'dark:!text-emerald-300'`
- สีหลัก (เช่น `emerald-600`) และฟอนต์ ตั้งใน `tailwind.config.js` (และ `tailwind.login.config.js` สำหรับหน้า Login)

## ฟอนต์ (Sarabun, Prompt)

ฟอนต์เก็บในเว็บเราเอง (`public/fonts/`) ไม่โหลดจาก Google Fonts แล้ว เพื่อให้ CSP อนุญาตเฉพาะโดเมนตัวเอง
ถ้าต้องการเพิ่มน้ำหนักฟอนต์หรือเปลี่ยนฟอนต์: แก้ `scripts/build-fonts.cjs` แล้วรัน

```bash
npm run build:fonts && npm run build:css
```

## CSP

`app/Core/SecurityHeaders.php` อนุญาตเฉพาะไฟล์จากเว็บตัวเอง ถ้าเพิ่ม `<style>` หรือ `<script>` แบบ inline
ต้องใส่ `nonce="<?= \App\Core\SecurityHeaders::nonce() ?>"` ทุกครั้ง ไม่อย่างนั้น browser จะไม่ยอมรัน

## Alpine.js (CSP build)

ระบบใช้ `public/js/alpine-csp.min.js` (Alpine CSP build) เพื่อให้ CSP ไม่ต้องมี `'unsafe-eval'`
คำสั่งใน `x-data`, `@click`, `x-text` ฯลฯ จึงเขียนได้แบบจำกัด:

- ห้ามใช้ `;` หลายคำสั่ง → ใช้ `$do(a, b)` เช่น `@click="$do(setPerPage(5), open = false)"`
- ห้ามใช้ arrow function, `if (...) {}`, template literal (`` `${x}` ``), `?.` → ใช้ `a ? b : c`, `'ข้อความ ' + x`, `(x ? x.y : '')`
- ห้ามเรียก global (`String`, `Number`, `parseFloat`, `Math`, `window`, ฟังก์ชันของหน้า) → ใช้ magic ใน `public/js/alpine-magics.js`
  เช่น `$str()`, `$num()`, `$float()`, `$int()`, `$min()`, `$floor()`, `$fmtM()`, `$icons()`, `$notify.warning()`, `$guard()`, `$val()`
- `x-data` ที่มี method/getter → ลงทะเบียนด้วย `Alpine.data('ชื่อ', ...)` ใน `<script nonce>` แล้วใช้ `x-data="ชื่อ"`
  (ใช้ pattern `if (window.Alpine) register(); else document.addEventListener('alpine:init', register)` เพื่อให้ทำงานกับการเปลี่ยนหน้าแบบ SPA)
- ถ้าเขียนผิด browser จะแสดง `Alpine Expression Error` ใน console
