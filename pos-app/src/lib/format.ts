const VND = new Intl.NumberFormat('vi-VN', {
  style: 'currency',
  currency: 'VND',
  maximumFractionDigits: 0,
});

const NUM = new Intl.NumberFormat('vi-VN');

export const formatVND = (n: number | null | undefined): string =>
  VND.format(Number(n ?? 0));

export const formatNumber = (n: number | null | undefined): string =>
  NUM.format(Number(n ?? 0));

export const parseVND = (s: string): number => {
  const cleaned = s.replace(/[^\d-]/g, '');
  const n = Number(cleaned);
  return Number.isFinite(n) ? n : 0;
};
