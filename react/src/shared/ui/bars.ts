// Thanh / cột tỉ lệ không dùng style nội tuyến: làm tròn về bậc 5 % và lấy lớp Tailwind viết sẵn (JIT chỉ sinh lớp có trong mã nguồn).
// Dùng chung cho biểu đồ cột của màn Thống kê và Nhật ký hoạt động.

const W = [
  'w-0',
  'w-[5%]',
  'w-[10%]',
  'w-[15%]',
  'w-[20%]',
  'w-[25%]',
  'w-[30%]',
  'w-[35%]',
  'w-[40%]',
  'w-[45%]',
  'w-[50%]',
  'w-[55%]',
  'w-[60%]',
  'w-[65%]',
  'w-[70%]',
  'w-[75%]',
  'w-[80%]',
  'w-[85%]',
  'w-[90%]',
  'w-[95%]',
  'w-full',
] as const
const H = [
  'h-0',
  'h-[5%]',
  'h-[10%]',
  'h-[15%]',
  'h-[20%]',
  'h-[25%]',
  'h-[30%]',
  'h-[35%]',
  'h-[40%]',
  'h-[45%]',
  'h-[50%]',
  'h-[55%]',
  'h-[60%]',
  'h-[65%]',
  'h-[70%]',
  'h-[75%]',
  'h-[80%]',
  'h-[85%]',
  'h-[90%]',
  'h-[95%]',
  'h-full',
] as const

/** Bậc 0…20 (mỗi bậc 5 %); có giá trị > 0 thì ít nhất bậc 1 để còn thấy vạch. */
export function step(percent: number): number {
  if (!Number.isFinite(percent) || percent <= 0) return 0
  return Math.max(1, Math.min(20, Math.round(percent / 5)))
}
export const widthClass = (percent: number) => W[step(percent)]!
export const heightClass = (percent: number) => H[step(percent)]!
