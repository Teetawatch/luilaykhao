#!/bin/bash
# ดับเบิลคลิกบน Mac = กรอกแบบฟอร์มลงทะเบียนจาก data.json ในโฟลเดอร์นี้ (ตัวเดียวกับ เริ่มกรอกฟอร์ม.bat ของ Windows)
# ครั้งแรกติดตั้ง Bun + playwright-core ให้เอง (ต้องต่อเน็ต) · มี Node.js 18+ อยู่แล้วใช้ตัวนั้นได้เลย
# Mac ไม่ยอมเปิด ("ไม่สามารถตรวจสอบผู้พัฒนา"): System Settings → Privacy & Security → Open Anyway
#   หรือเปิด Terminal พิมพ์ bash แล้วเว้นวรรค ลากไฟล์นี้ใส่ แล้วกด Enter

cd "$(dirname "$0")" || exit 1
export PATH="$HOME/.bun/bin:/opt/homebrew/bin:/usr/local/bin:$PATH"
TOOLS="${AUTOFILL_TOOLS:-$HOME/Library/Application Support/luilaykhao-autofill}"

finish() {
  echo
  read -r -p "กด Enter เพื่อปิดหน้าต่างนี้..." _
  exit "${1:-0}"
}

if [ ! -f autofill.js ]; then
  echo "❌ ไม่พบ autofill.js — แตก ZIP ทั้งไฟล์ก่อน แล้วดับเบิลคลิกไฟล์นี้ใหม่"
  finish 1
fi

RUN=""
if command -v bun >/dev/null 2>&1; then
  RUN="bun"
elif command -v node >/dev/null 2>&1 && node -e 'process.exit(+process.versions.node.split(".")[0]>=18?0:1)'; then
  RUN="node"
fi

if [ -z "$RUN" ]; then
  echo "กำลังติดตั้ง Bun (ครั้งแรกครั้งเดียว รอสักครู่)..."
  curl -fsSL https://bun.sh/install | bash >/dev/null
  if [ -x "$HOME/.bun/bin/bun" ]; then
    RUN="bun"
  else
    echo "❌ ติดตั้ง Bun ไม่สำเร็จ — เช็กอินเทอร์เน็ตแล้วลองใหม่ หรือติดตั้ง Node.js จาก https://nodejs.org"
    finish 1
  fi
fi

if [ ! -f "$TOOLS/node_modules/playwright-core/package.json" ]; then
  echo "กำลังติดตั้ง playwright-core (ครั้งแรกครั้งเดียว)..."
  mkdir -p "$TOOLS"
  [ -f "$TOOLS/package.json" ] || echo '{"private": true}' > "$TOOLS/package.json"
  if [ "$RUN" = "node" ]; then
    (cd "$TOOLS" && npm install playwright-core --no-audit --no-fund --loglevel=error)
  else
    (cd "$TOOLS" && bun add playwright-core)
  fi
  if [ ! -f "$TOOLS/node_modules/playwright-core/package.json" ]; then
    echo "❌ ติดตั้ง playwright-core ไม่สำเร็จ — เช็กอินเทอร์เน็ตแล้วลองใหม่"
    finish 1
  fi
fi

# สคริปต์ล่าสุดจากโฟลเดอร์นี้ + playwright-core ที่ติดตั้งไว้ที่เดียว · โฟลเดอร์ที่รัน = ที่หา data.json
cp -f autofill.js "$TOOLS/autofill.js"
"$RUN" "$TOOLS/autofill.js" || finish 1
