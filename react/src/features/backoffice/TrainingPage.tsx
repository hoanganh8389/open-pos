// [2026-11-25 Võ Hoàng] Màn Đào tạo (thay pos-training.php): bài đào tạo nhân viên từ bảng chung của website (đóng góp)
import { useState } from 'react'
import { BookOpen, ChevronDown, Download } from 'lucide-react'
import { useTraining } from '@/api/hooks/wpPages'
import type { TrainingItem, TrainingLesson } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { cn } from '@/lib/utils'

// Như trang cũ: cột trái danh sách bài, bên phải nội dung bài chọn — từng chủ đề, mỗi chủ đề các bài học (video YouTube, mô tả,
// câu hỏi thường gặp bấm mở, tài liệu tham khảo mở tab mới).

export default function TrainingPage() {
  const q = useTraining()
  const items = q.data?.items ?? []
  const [picked, setPicked] = useState<number | null>(null)
  const current = items.find((t) => t.id === picked) ?? items[0] ?? null

  return (
    <PageShell title="Đào tạo nhân viên">
      <PageState
        ready={!!q.data}
        error={q.error}
        errorTitle="Không tải được bài đào tạo"
        onRetry={() => void q.refetch()}
        empty={!current}
        emptyText="Chưa có bài học. Vui lòng liên hệ quản lý để thêm nội dung đào tạo."
      >
        {current && (
          <div className="flex flex-col gap-3 md:flex-row">
            <nav aria-label="Bài đào tạo" className="flex shrink-0 flex-col gap-1 rounded-lg border bg-card p-2 md:w-72">
              {items.map((t) => (
                <Button
                  key={t.id}
                  variant={t.id === current.id ? 'secondary' : 'ghost'}
                  className="h-auto justify-start whitespace-normal py-2 text-left"
                  onClick={() => setPicked(t.id)}
                >
                  <BookOpen /> {t.title}
                </Button>
              ))}
            </nav>
            <TrainingBody item={current} />
          </div>
        )}
      </PageState>
    </PageShell>
  )
}

function TrainingBody({ item }: { item: TrainingItem }) {
  return (
    <section className="min-w-0 flex-1 space-y-4">
      <header>
        <h2 className="text-lg font-semibold">{item.title}</h2>
        <p className="text-sm text-muted-foreground">
          {item.type ? `${item.type} / ` : ''}
          {item.tabs.length} chủ đề
        </p>
      </header>
      {item.tabs.map((tab, ti) => (
        <div key={ti} className="space-y-3">
          <h3 className="text-base font-semibold text-primary">{tab.title}</h3>
          <div className="grid gap-3 xl:grid-cols-2">
            {tab.lessons.map((l, li) => (
              <Lesson key={li} n={li + 1} lesson={l} />
            ))}
          </div>
        </div>
      ))}
    </section>
  )
}

function Lesson({ n, lesson }: { n: number; lesson: TrainingLesson }) {
  return (
    <Card size="sm">
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <span className="flex size-6 items-center justify-center rounded-full bg-primary text-xs text-primary-foreground">{n}</span>
          {lesson.title}
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        {lesson.youtubeId && (
          <div className="aspect-video overflow-hidden rounded-lg bg-muted">
            <iframe className="size-full" src={`https://www.youtube.com/embed/${lesson.youtubeId}`} title={lesson.title} allowFullScreen />
          </div>
        )}
        {lesson.description && <p className="whitespace-pre-line text-sm">{lesson.description}</p>}
        {lesson.faqs.length > 0 && (
          <div className="space-y-1">
            <div className="text-sm font-semibold">Câu hỏi thường gặp</div>
            {lesson.faqs.map((f, i) => (
              <Faq key={i} question={f.question} answer={f.answer} />
            ))}
          </div>
        )}
        {lesson.resources.length > 0 && (
          <div className="space-y-1">
            <div className="text-sm font-semibold">Tài liệu tham khảo</div>
            {lesson.resources.map((r, i) => (
              <a key={i} href={r.url} target="_blank" rel="noreferrer" className="flex items-center gap-2 rounded-md border p-2 text-sm hover:bg-muted">
                <Download className="size-4 text-muted-foreground" />
                <span className="flex-1">{r.title}</span>
                <span className="text-xs text-muted-foreground">{r.type}</span>
              </a>
            ))}
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function Faq({ question, answer }: { question: string; answer: string }) {
  const [open, setOpen] = useState(false)
  return (
    <div className="rounded-md border">
      <Button variant="ghost" className="h-auto w-full justify-between whitespace-normal py-2 text-left" aria-expanded={open} onClick={() => setOpen(!open)}>
        {question}
        <ChevronDown className={cn('transition-transform', open && 'rotate-180')} />
      </Button>
      {open && <p className="whitespace-pre-line px-3 pb-2 text-sm text-muted-foreground">{answer}</p>}
    </div>
  )
}
