// Ghép lớp CSS giữ đúng thứ tự (lớp màn cũ trước, lớp trạng thái, rồi lớp thêm) — không gộp hay đổi chỗ như tailwind-merge.
export const joinClasses = (...parts: (string | false | null | undefined)[]) => parts.filter(Boolean).join(' ')
