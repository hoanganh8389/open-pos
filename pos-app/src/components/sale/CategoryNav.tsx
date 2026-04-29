import { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Products } from '@/api';
import type { CategoryNode } from '@/api/products';
import { ChevronDown, ChevronLeft, ChevronRight, Eye, EyeOff, Loader2, Minimize2, Tag } from 'lucide-react';
import { cn } from '@/lib/utils';

interface CategoryNavProps {
  selectedPath: string;
  onSelect: (path: string) => void;
  onCollapseSidebar?: () => void;
}

export function CategoryNav({ selectedPath, onSelect, onCollapseSidebar }: CategoryNavProps) {
  const q = useQuery({
    queryKey: ['categories'],
    queryFn: () => Products.getCategories(),
    staleTime: 5 * 60 * 1000,
  });

  /** Set of paths currently expanded. */
  const [openPaths, setOpenPaths] = useState<Set<string>>(new Set());
  /** Hide categories whose total_product_count = 0 (and have no kept descendants). */
  const [hideEmpty, setHideEmpty] = useState(true);

  // Auto-expand ancestors of selectedPath whenever it changes
  useEffect(() => {
    if (!selectedPath) return;
    setOpenPaths((prev) => {
      const next = new Set(prev);
      const parts = selectedPath.split('/');
      for (let i = 1; i < parts.length; i++) {
        next.add(parts.slice(0, i).join('/'));
      }
      next.add(selectedPath);
      return next;
    });
  }, [selectedPath]);

  function togglePath(path: string) {
    setOpenPaths((prev) => {
      const next = new Set(prev);
      if (next.has(path)) next.delete(path);
      else next.add(path);
      return next;
    });
  }

  function collapseAll() {
    setOpenPaths(new Set());
  }

  const tree = useMemo(() => {
    const raw = q.data ?? [];
    if (!hideEmpty) return raw;
    return filterEmpty(raw);
  }, [q.data, hideEmpty]);

  if (q.isLoading) {
    return (
      <div className="flex h-full items-center justify-center text-sm text-muted-foreground">
        <Loader2 className="mr-2 h-4 w-4 animate-spin" /> Đang tải danh mục…
      </div>
    );
  }
  if (q.isError) {
    return (
      <div className="p-3 text-sm text-destructive">
        Lỗi tải danh mục: {(q.error as { message?: string })?.message ?? 'unknown'}
      </div>
    );
  }

  return (
    <div className="flex h-full flex-col">
      <div className="flex shrink-0 items-center gap-1 border-b px-1.5 py-1">
        <Tag className="h-3.5 w-3.5 text-muted-foreground" />
        <span className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
          Danh mục
        </span>
        <button
          type="button"
          onClick={collapseAll}
          disabled={openPaths.size === 0}
          className="ml-1 inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-30"
          title="Thu gọn tất cả"
        >
          <Minimize2 className="h-3 w-3" />
        </button>
        <button
          type="button"
          onClick={() => setHideEmpty((v) => !v)}
          className={cn(
            'inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] hover:bg-accent',
            hideEmpty ? 'text-primary' : 'text-muted-foreground',
          )}
          title={hideEmpty ? 'Hiển thị danh mục rỗng' : 'Ẩn danh mục rỗng'}
        >
          {hideEmpty ? <EyeOff className="h-3 w-3" /> : <Eye className="h-3 w-3" />}
        </button>
        {onCollapseSidebar && (
          <button
            type="button"
            onClick={onCollapseSidebar}
            className="ml-auto rounded p-0.5 text-muted-foreground hover:bg-accent hover:text-foreground"
            title="Thu gọn thanh danh mục"
            aria-label="Thu gọn thanh danh mục"
          >
            <ChevronLeft className="h-4 w-4" />
          </button>
        )}
      </div>
      <nav className="min-h-0 flex-1 overflow-y-auto px-1.5 py-1.5 text-[13px]">
        <button
          type="button"
          onClick={() => onSelect('')}
          className={cn(
            'mb-0.5 flex w-full items-center gap-2 rounded-md px-2 py-1 text-left transition',
            selectedPath === ''
              ? 'bg-primary text-primary-foreground font-medium'
              : 'hover:bg-accent hover:text-accent-foreground',
          )}
        >
          <Tag className="h-3.5 w-3.5" />
          Tất cả
        </button>
        {tree.map((node) => (
          <CategoryItem
            key={node.id || node.path}
            node={node}
            selectedPath={selectedPath}
            onSelect={onSelect}
            depth={0}
            openPaths={openPaths}
            onToggle={togglePath}
          />
        ))}
        {tree.length === 0 && (
          <p className="px-2 py-3 text-xs text-muted-foreground">
            Không có danh mục nào{hideEmpty ? ' (đang ẩn các danh mục rỗng)' : ''}.
          </p>
        )}
      </nav>
    </div>
  );
}

interface CategoryItemProps {
  node: CategoryNode;
  selectedPath: string;
  onSelect: (path: string) => void;
  depth: number;
  openPaths: Set<string>;
  onToggle: (path: string) => void;
}

function CategoryItem({ node, selectedPath, onSelect, depth, openPaths, onToggle }: CategoryItemProps) {
  const isSelected = selectedPath === node.path;
  const hasChildren = node.has_children && node.children.length > 0;
  const open = openPaths.has(node.path);

  return (
    <div>
      <div className="flex items-center">
        {hasChildren ? (
          <button
            type="button"
            onClick={(e) => {
              e.stopPropagation();
              onToggle(node.path);
            }}
            className="flex h-5 w-5 shrink-0 items-center justify-center rounded text-muted-foreground hover:bg-accent"
            style={{ marginLeft: depth * 10 }}
            aria-label={open ? 'Thu gọn' : 'Mở rộng'}
          >
            {open ? <ChevronDown className="h-3.5 w-3.5" /> : <ChevronRight className="h-3.5 w-3.5" />}
          </button>
        ) : (
          <span className="h-5 w-5 shrink-0" style={{ marginLeft: depth * 10 }} />
        )}
        <button
          type="button"
          onClick={() => onSelect(node.path)}
          className={cn(
            'flex flex-1 items-center justify-between rounded-md px-1.5 py-0.5 text-left transition',
            isSelected
              ? 'bg-primary text-primary-foreground font-medium'
              : 'hover:bg-accent hover:text-accent-foreground',
          )}
        >
          <span className="truncate">{node.name || node.code || node.path}</span>
          {node.total_product_count > 0 && (
            <span
              className={cn(
                'ml-2 shrink-0 rounded-full px-1.5 py-0 text-[10px] tabular-nums',
                isSelected
                  ? 'bg-primary-foreground/20 text-primary-foreground'
                  : 'bg-muted text-muted-foreground',
              )}
            >
              {node.total_product_count}
            </span>
          )}
        </button>
      </div>
      {hasChildren && open && (
        <div>
          {node.children.map((child) => (
            <CategoryItem
              key={child.id || child.path}
              node={child}
              selectedPath={selectedPath}
              onSelect={onSelect}
              depth={depth + 1}
              openPaths={openPaths}
              onToggle={onToggle}
            />
          ))}
        </div>
      )}
    </div>
  );
}

/** Recursively drop nodes whose total_product_count == 0 AND no descendants kept. */
function filterEmpty(nodes: CategoryNode[]): CategoryNode[] {
  const out: CategoryNode[] = [];
  for (const n of nodes) {
    const kids = n.children && n.children.length > 0 ? filterEmpty(n.children) : [];
    const keep = n.total_product_count > 0 || kids.length > 0;
    if (keep) {
      out.push({ ...n, children: kids, has_children: kids.length > 0 });
    }
  }
  return out;
}
