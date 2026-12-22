import { defineStore } from 'pinia';
import api from '../lib/axios';

// คำขอ /categories ที่กำลังวิ่งอยู่ — หัวเว็บ ท้ายเว็บ และหน้าแรกขอพร้อมกันตอนเปิดเว็บ ใช้คำขอเดียวกัน
let publicRequest = null;

export const useCategoriesStore = defineStore('categories', {
  state: () => ({
    categories: [],
    // หมวดหมู่ที่ลูกค้าเห็น (เฉพาะที่เปิดอยู่) — แยกจาก `categories` ที่หน้าแอดมินเขียนทับด้วยรายการทั้งหมด
    publicCategories: null,
    loading: false,
  }),

  actions: {
    /** หมวดหมู่หน้าเว็บ — ดึงครั้งเดียวต่อการเปิดเว็บ เรียกซ้อนกันได้ */
    async fetchCategories() {
      if (this.publicCategories) {
        this.categories = this.publicCategories;
        return this.publicCategories;
      }
      if (!publicRequest) {
        this.loading = true;
        publicRequest = api.get('/categories')
          .then((res) => {
            this.publicCategories = res.data.data || [];
            return this.publicCategories;
          })
          .finally(() => {
            publicRequest = null;
            this.loading = false;
          });
      }
      const list = await publicRequest;
      this.categories = list;
      return list;
    },

    async fetchAdminCategories() {
      this.loading = true;
      try {
        const res = await api.get('/admin/categories');
        this.categories = res.data.data;
        return this.categories;
      } finally {
        this.loading = false;
      }
    },

    async createCategory(data) {
      const res = await api.post('/admin/categories', data);
      await this.fetchAdminCategories();
      return res.data.data;
    },

    async updateCategory(id, data) {
      const res = await api.put(`/admin/categories/${id}`, data);
      await this.fetchAdminCategories();
      return res.data.data;
    },

    async deleteCategory(id) {
      const res = await api.delete(`/admin/categories/${id}`);
      await this.fetchAdminCategories();
      return res.data.data;
    },

    async reorderCategories(ids) {
      await api.post('/admin/categories/reorder', { ids });
    },
  },
});
