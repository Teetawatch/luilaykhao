<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title"><span class="material-symbols-rounded heading-icon">star</span> จัดการรีวิว</h1>
        <p class="page-subtitle">ดูและตอบกลับรีวิวจากลูกค้า</p>
      </div>
    </div>

    <!-- โหมดอนุมัติรีวิว (ตั้งค่าที่ /admin/settings) + รีวิวที่ค้างรอ -->
    <div v-if="meta" class="approval-banner" :class="{ 'approval-banner--on': meta.requires_approval }">
      <span class="material-symbols-rounded">{{ meta.requires_approval ? 'fact_check' : 'public' }}</span>
      <div class="approval-text">
        <strong>{{ meta.requires_approval ? 'เปิดโหมดอนุมัติรีวิวอยู่' : 'รีวิวแสดงทันทีโดยไม่ต้องอนุมัติ' }}</strong>
        <span>
          {{ meta.requires_approval
            ? 'รีวิวใหม่จะขึ้นหน้าทริปหลังแอดมินกดอนุมัติเท่านั้น'
            : 'เปิดโหมดอนุมัติได้ที่ ตั้งค่าระบบ → รีวิวจากลูกค้า' }}
          <template v-if="meta.pending_count"> · รออนุมัติ {{ meta.pending_count }} รายการ</template>
        </span>
      </div>
      <button v-if="meta.pending_count && filters.status !== 'pending'" class="btn-secondary btn-sm" @click="showPending">
        ดูที่รออนุมัติ
      </button>
      <button v-if="meta.pending_count" class="btn-primary btn-sm" :disabled="bulkApproving" @click="approveAllPending">
        <span class="material-symbols-rounded" style="font-size:16px;">done_all</span>
        อนุมัติทั้งหมด ({{ meta.pending_count }})
      </button>
    </div>

    <!-- Filters -->
    <div class="filter-bar">
      <input
        v-model="filters.search"
        type="text"
        placeholder="ค้นหาชื่อลูกค้า, ความคิดเห็น..."
        class="filter-input"
        @input="debouncedLoad" />
      <select v-model="filters.rating" class="filter-select" @change="loadReviews">
        <option value="">ทุกคะแนน</option>
        <option v-for="s in [5,4,3,2,1]" :key="s" :value="s">{{ s }} ดาว</option>
      </select>
      <select v-model="filters.status" class="filter-select" @change="loadReviews()">
        <option value="">ทุกสถานะ</option>
        <option value="pending">รออนุมัติ</option>
        <option value="approved">แสดงอยู่</option>
        <option value="hidden">ซ่อน / ไม่อนุมัติ</option>
      </select>
    </div>

    <!-- Stats Row -->
    <div class="review-stats" v-if="stats">
      <div class="rs-card">
        <span class="rs-val">{{ stats.total }}</span>
        <span class="rs-lbl">รีวิวทั้งหมด</span>
      </div>
      <div class="rs-card rs-gold">
        <span class="rs-val">{{ stats.avg_rating?.toFixed(1) }} <span class="material-symbols-rounded" style="font-size:18px; vertical-align:middle;">star</span></span>
        <span class="rs-lbl">คะแนนเฉลี่ย</span>
      </div>
      <div class="rs-card rs-green">
        <span class="rs-val">{{ stats.approved }}</span>
        <span class="rs-lbl">เผยแพร่</span>
      </div>
      <div v-if="meta?.pending_count" class="rs-card rs-amber">
        <span class="rs-val">{{ meta.pending_count }}</span>
        <span class="rs-lbl">รออนุมัติ</span>
      </div>
      <div class="rs-card rs-gray">
        <span class="rs-val">{{ stats.pending_reply }}</span>
        <span class="rs-lbl">รอตอบกลับ</span>
      </div>
    </div>

    <div class="loading-state" v-if="loading"><div class="spinner"></div></div>

    <template v-else>
      <div class="reviews-list">
        <div
          v-for="r in reviews"
          :key="r.id"
          class="review-card"
          :class="{ 'review-hidden': !r.is_approved && !r.awaiting_approval, 'review-pending': r.awaiting_approval }">

          <div v-if="r.awaiting_approval" class="pending-tag">
            <span class="material-symbols-rounded" style="font-size:15px;">schedule</span>
            รออนุมัติ — ยังไม่แสดงบนหน้าทริป
          </div>
          <div v-else-if="!r.is_approved" class="hidden-tag">
            <span class="material-symbols-rounded" style="font-size:15px;">visibility_off</span>
            ไม่แสดง
          </div>

          <!-- Header -->
          <div class="review-header">
            <div class="reviewer-info">
              <div class="avatar">{{ r.user_name?.charAt(0)?.toUpperCase() }}</div>
              <div>
                <p class="reviewer-name">{{ r.user_name }}</p>
                <p v-if="r.posted_by" class="reviewer-email">แอดมินส่งแทน · {{ r.posted_by }}</p>
                <p v-else class="reviewer-email">{{ r.user_email }}</p>
              </div>
            </div>
            <div class="review-meta">
              <div class="stars">
                <span v-for="s in 5" :key="s" class="material-symbols-rounded" :class="s <= r.rating ? 'star-on' : 'star-off'">star</span>
              </div>
              <span class="review-date">{{ formatDate(r.created_at) }}</span>
              <span class="trip-badge">{{ r.trip_title }}</span>
            </div>
          </div>

          <!-- Comment -->
          <p v-if="r.comment" class="review-comment">{{ r.comment }}</p>

          <!-- Images -->
          <div v-if="r.images?.length" class="review-images">
            <img
              v-for="(img, i) in r.images"
              :key="i"
              :src="img"
              class="review-img"
              @click="previewImage = img" />
          </div>

          <!-- Admin Reply -->
          <div v-if="r.admin_reply" class="admin-reply-box">
            <p class="admin-reply-label">
              <span class="material-symbols-rounded" style="font-size:14px; vertical-align:text-bottom;">reply</span> ตอบกลับโดย {{ r.admin_replied_by }}
            </p>
            <p class="admin-reply-text">{{ r.admin_reply }}</p>
          </div>

          <!-- Reply Form -->
          <div v-if="replyingId === r.id" class="reply-form">
            <textarea
              v-model="replyText"
              rows="3"
              placeholder="พิมพ์คำตอบกลับ..."
              class="reply-textarea"></textarea>
            <div class="reply-actions">
              <button class="btn-primary btn-sm" @click="submitReply(r.id)" :disabled="!replyText || submitting">
                <span class="material-symbols-rounded" style="font-size:16px;">send</span> ส่งคำตอบ
              </button>
              <button class="btn-secondary btn-sm" @click="replyingId = null">ยกเลิก</button>
            </div>
          </div>

          <!-- Actions -->
          <div class="review-actions">
            <template v-if="r.awaiting_approval">
              <button class="action-btn action-approve" @click="approve(r)">
                <span class="material-symbols-rounded" style="font-size:16px;">check_circle</span> อนุมัติให้แสดง
              </button>
              <button class="action-btn" @click="reject(r)">
                <span class="material-symbols-rounded" style="font-size:16px;">block</span> ไม่อนุมัติ
              </button>
            </template>
            <button
              class="action-btn"
              @click="toggleReply(r.id)"
              :class="{ 'action-active': replyingId === r.id }">
              <span class="material-symbols-rounded" style="font-size:16px;">reply</span>
              {{ r.admin_reply ? 'แก้ไขคำตอบ' : 'ตอบกลับ' }}
            </button>
            <button v-if="!r.awaiting_approval" class="action-btn" @click="toggleApproval(r)">
              <span class="material-symbols-rounded" style="font-size:16px;">{{ r.is_approved ? 'visibility_off' : 'visibility' }}</span>
              {{ r.is_approved ? 'ซ่อน' : 'เผยแพร่' }}
            </button>
            <button class="action-btn action-danger" @click="deleteReview(r.id)">
              <span class="material-symbols-rounded" style="font-size:16px;">delete</span> ลบ
            </button>
          </div>
        </div>

        <div v-if="reviews.length === 0" class="empty-state">
          ยังไม่มีรีวิว
        </div>
      </div>

      <!-- Pagination -->
      <div v-if="meta && meta.last_page > 1" class="pagination">
        <button
          v-for="p in meta.last_page"
          :key="p"
          @click="loadReviews(p)"
          class="page-btn"
          :class="{ 'page-active': p === meta.current_page }">
          {{ p }}
        </button>
      </div>
    </template>

    <!-- Image Preview -->
    <div v-if="previewImage" class="img-preview-overlay" @click="previewImage = null">
      <img :src="previewImage" class="img-preview" />
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import api from '../../lib/axios';

const reviews = ref([]);
const meta = ref(null);
const stats = ref(null);
const loading = ref(false);
const replyingId = ref(null);
const replyText = ref('');
const submitting = ref(false);
const previewImage = ref(null);

const filters = reactive({ search: '', rating: '', status: '' });
const bulkApproving = ref(false);

let debounceTimer = null;
function debouncedLoad() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => loadReviews(), 400);
}

async function loadReviews(page = 1) {
  loading.value = true;
  try {
    const params = { page, per_page: 10 };
    if (filters.search) params.search = filters.search;
    if (filters.rating) params.rating = filters.rating;
    if (filters.status) params.status = filters.status;

    const res = await api.get('/admin/reviews', { params });
    reviews.value = res.data.data;
    meta.value = res.data.meta;
    computeStats();
  } finally {
    loading.value = false;
  }
}

function computeStats() {
  const total = meta.value?.total ?? reviews.value.length;
  const approved = reviews.value.filter(r => r.is_approved).length;
  const withRating = reviews.value.filter(r => r.rating);
  const avg = withRating.length ? withRating.reduce((a, r) => a + r.rating, 0) / withRating.length : 0;
  const pendingReply = reviews.value.filter(r => !r.admin_reply).length;
  stats.value = { total, approved, avg_rating: avg, pending_reply: pendingReply };
}

function toggleReply(id) {
  if (replyingId.value === id) {
    replyingId.value = null;
    replyText.value = '';
  } else {
    replyingId.value = id;
    const r = reviews.value.find(r => r.id === id);
    replyText.value = r?.admin_reply || '';
  }
}

async function submitReply(id) {
  if (!replyText.value) return;
  submitting.value = true;
  try {
    await api.post(`/admin/reviews/${id}/reply`, { reply: replyText.value });
    const r = reviews.value.find(r => r.id === id);
    if (r) r.admin_reply = replyText.value;
    replyingId.value = null;
    replyText.value = '';
  } catch {
    alert('ตอบกลับไม่สำเร็จ');
  } finally {
    submitting.value = false;
  }
}

async function toggleApproval(r) {
  try {
    const res = await api.put(`/admin/reviews/${r.id}/toggle-approval`);
    r.is_approved = res.data.data.is_approved;
    r.awaiting_approval = false;
    computeStats();
  } catch {
    alert('เกิดข้อผิดพลาด');
  }
}

// รีวิวที่รออนุมัติ — อนุมัติ = ขึ้นหน้าทริป + ลูกค้าได้ Coin และแจ้งเตือน
async function decide(r, action) {
  const wasPending = r.awaiting_approval;
  try {
    const res = await api.post(`/admin/reviews/${r.id}/${action}`);
    r.is_approved = res.data.data.is_approved;
    r.awaiting_approval = false;
    if (wasPending && meta.value?.pending_count) meta.value.pending_count -= 1;
    if (filters.status === 'pending') reviews.value = reviews.value.filter(x => x.id !== r.id);
    computeStats();
  } catch (e) {
    alert(e?.response?.data?.message || 'เกิดข้อผิดพลาด');
  }
}

const approve = (r) => decide(r, 'approve');
const reject = (r) => decide(r, 'reject');

async function approveAllPending() {
  if (!confirm(`อนุมัติรีวิวที่รออยู่ทั้งหมด ${meta.value?.pending_count || 0} รายการ ให้ขึ้นแสดงบนหน้าทริป?`)) return;
  bulkApproving.value = true;
  try {
    await api.post('/admin/reviews/approve-pending');
    await loadReviews(meta.value?.current_page || 1);
  } catch (e) {
    alert(e?.response?.data?.message || 'อนุมัติไม่สำเร็จ');
  } finally {
    bulkApproving.value = false;
  }
}

function showPending() {
  filters.status = 'pending';
  loadReviews();
}

async function deleteReview(id) {
  if (!confirm('ต้องการลบรีวิวนี้หรือไม่?')) return;
  try {
    await api.delete(`/admin/reviews/${id}`);
    reviews.value = reviews.value.filter(r => r.id !== id);
    computeStats();
  } catch {
    alert('ลบไม่สำเร็จ');
  }
}

function formatDate(d) {
  if (!d) return '-';
  return new Date(d).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: 'numeric' });
}

onMounted(() => loadReviews());
</script>

<style scoped>
@import url('./admin-shared.css');

.filter-bar {
  display: flex;
  gap: 10px;
  margin-bottom: 20px;
  flex-wrap: wrap;
}

.filter-input {
  flex: 1;
  min-width: 200px;
  padding: 9px 14px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  font-size: 14px;
  outline: none;
  background: var(--color-white);
  color: var(--color-text-dark);
}

.filter-input:focus { border-color: var(--color-accent); }

.filter-select {
  padding: 9px 12px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  font-size: 14px;
  outline: none;
  background: var(--color-white);
  color: var(--color-text-dark);
  cursor: pointer;
}

.filter-select:focus { border-color: var(--color-accent); }

/* Stats */
.review-stats {
  display: flex;
  gap: 12px;
  margin-bottom: 20px;
  flex-wrap: wrap;
}

.rs-card {
  flex: 1;
  min-width: 110px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  padding: 14px;
  text-align: center;
}

.rs-val {
  display: block;
  font-size: 22px;
  font-weight: 700;
  color: var(--color-text-dark);
}

.rs-gold .rs-val { color: var(--color-gold); }
.rs-green .rs-val { color: #16a34a; }
.rs-gray .rs-val { color: var(--color-text-muted); }

.rs-lbl {
  font-size: 11px;
  color: var(--color-text-muted);
  margin-top: 2px;
}

/* Review Cards */
.reviews-list {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.review-card {
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 12px;
  padding: 20px;
  transition: box-shadow 0.15s;
}

.review-card:hover {
  box-shadow: 0 4px 16px rgba(17,24,39,0.06);
}

.review-hidden {
  opacity: 0.55;
  border-style: dashed;
}

.review-pending {
  border-color: #f5c46b;
  background: #fffbf2;
}

.pending-tag,
.hidden-tag {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin-bottom: 12px;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 600;
}

.pending-tag { background: #fdecc8; color: #8a5a00; }
.hidden-tag { background: var(--color-sand); color: var(--color-text-muted); }

.rs-amber .rs-val { color: #b7791f; }

.approval-banner {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  padding: 12px 16px;
  margin-bottom: 16px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  background: var(--color-white);
  color: var(--color-text-muted);
}

.approval-banner--on { border-color: #f5c46b; background: #fffbf2; }
.approval-banner > .material-symbols-rounded { font-size: 22px; color: var(--color-accent); }
.approval-banner--on > .material-symbols-rounded { color: #b7791f; }

.approval-text {
  flex: 1;
  min-width: 200px;
  display: flex;
  flex-direction: column;
  gap: 2px;
  font-size: 13px;
}

.approval-text strong { color: var(--color-text-dark); font-size: 14px; }

.review-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 12px;
  flex-wrap: wrap;
}

.reviewer-info {
  display: flex;
  align-items: center;
  gap: 10px;
}

.avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: var(--color-accent);
  color: var(--color-white);
  font-weight: 700;
  font-size: 15px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.reviewer-name {
  font-size: 14px;
  font-weight: 600;
  color: var(--color-text-dark);
  margin: 0;
}

.reviewer-email {
  font-size: 12px;
  color: var(--color-text-muted);
  margin: 0;
}

.review-meta {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.stars {
  font-size: 16px;
  letter-spacing: 0px;
  display: flex;
  gap: 2px;
}

.star-on { color: var(--color-gold); font-size:18px; }
.star-off { color: var(--color-sand-dark); font-size:18px;}

.review-date {
  font-size: 12px;
  color: var(--color-text-mid);
}

.trip-badge {
  font-size: 11px;
  background: var(--color-sand);
  color: var(--color-accent);
  border: 1px solid var(--color-sand-dark);
  border-radius: 20px;
  padding: 2px 10px;
  font-weight: 600;
}

.review-comment {
  font-size: 14px;
  color: var(--color-text-mid);
  line-height: 1.6;
  margin-bottom: 12px;
}

.review-images {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}

.review-img {
  width: 80px;
  height: 80px;
  border-radius: 8px;
  object-fit: cover;
  cursor: pointer;
  border: 1px solid var(--color-sand-dark);
  transition: opacity 0.15s;
}

.review-img:hover { opacity: 0.85; }

.admin-reply-box {
  background: var(--color-sand);
  border-left: 3px solid var(--color-accent);
  border-radius: 0 8px 8px 0;
  padding: 10px 14px;
  margin-bottom: 12px;
}

.admin-reply-label {
  font-size: 11px;
  font-weight: 700;
  color: var(--color-accent);
  margin: 0 0 4px;
}

.admin-reply-text {
  font-size: 13px;
  color: var(--color-text-mid);
  margin: 0;
}

.reply-form {
  margin-bottom: 12px;
}

.reply-textarea {
  width: 100%;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 10px 12px;
  font-size: 14px;
  resize: none;
  outline: none;
  box-sizing: border-box;
  font-family: 'DB Heavent', 'Anuphan', sans-serif;
}

.reply-textarea:focus { border-color: var(--color-accent); }

.reply-actions {
  display: flex;
  gap: 8px;
  margin-top: 8px;
}

.btn-sm {
  padding: 6px 14px;
  font-size: 13px;
}

.review-actions {
  display: flex;
  gap: 8px;
  padding-top: 12px;
  border-top: 1px solid var(--color-sand-dark);
  flex-wrap: wrap;
}

.action-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  font-size: 13px;
  font-weight: 500;
  color: var(--color-text-muted);
  background: var(--color-white);
  cursor: pointer;
  transition: all 0.15s;
}

.action-btn:hover {
  background: var(--color-sand);
  color: var(--color-text-dark);
}

.action-active {
  border-color: var(--color-accent);
  color: var(--color-accent);
  background: rgba(45, 122, 79, 0.05);
}

.action-approve {
  color: #fff;
  background: var(--color-accent);
  border-color: var(--color-accent);
}

.action-approve:hover {
  color: #fff;
  background: var(--color-accent);
  filter: brightness(0.95);
}

.action-danger {
  color: #dc2626;
  border-color: #fecaca;
}

.action-danger:hover {
  background: #fef2f2;
}

.pagination {
  display: flex;
  justify-content: center;
  gap: 6px;
  margin-top: 20px;
}

.page-btn {
  width: 34px;
  height: 34px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  font-size: 13px;
  font-weight: 600;
  color: var(--color-text-mid);
  background: var(--color-white);
  cursor: pointer;
  transition: all 0.15s;
}

.page-btn:hover { background: var(--color-sand); }
.page-active { background: var(--color-accent); color: var(--color-white); border-color: var(--color-accent); }

/* Image Preview */
.img-preview-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.85);
  z-index: 9999;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}

.img-preview {
  max-width: 90vw;
  max-height: 90vh;
  border-radius: 12px;
  object-fit: contain;
}
</style>
