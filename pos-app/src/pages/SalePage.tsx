import { useState } from 'react';
import { ChevronRight, Tag } from 'lucide-react';
import { CategoryNav } from '@/components/sale/CategoryNav';
import { ProductGrid } from '@/components/sale/ProductGrid';
import { CartPanel } from '@/components/sale/CartPanel';
import { cn } from '@/lib/utils';

export function SalePage() {
  const [categoryPath, setCategoryPath] = useState<string>('');
  const [navOpen, setNavOpen] = useState(true);

  return (
    <div
      className={cn(
        'grid h-full gap-0 overflow-hidden transition-[grid-template-columns] duration-200',
        navOpen ? 'grid-cols-[240px_1fr]' : 'grid-cols-[40px_1fr]',
        'grid-rows-[1fr_320px]',
      )}
    >
      <aside className="row-span-2 relative min-h-0 overflow-hidden border-r bg-card">
        {navOpen ? (
          <CategoryNav
            selectedPath={categoryPath}
            onSelect={setCategoryPath}
            onCollapseSidebar={() => setNavOpen(false)}
          />
        ) : (
          <button
            type="button"
            onClick={() => setNavOpen(true)}
            className="flex h-full w-full flex-col items-center gap-2 py-2 text-muted-foreground hover:bg-accent hover:text-foreground"
            title="Mở danh mục"
            aria-label="Mở danh mục"
          >
            <ChevronRight className="h-4 w-4" />
            <Tag className="h-4 w-4" />
            <span className="origin-center -rotate-90 whitespace-nowrap text-[11px] font-medium uppercase tracking-wider">
              Danh mục
            </span>
          </button>
        )}
      </aside>
      <main className="min-h-0 overflow-hidden bg-background">
        <ProductGrid categoryPath={categoryPath} />
      </main>
      <aside className="min-h-0 overflow-hidden border-t">
        <CartPanel />
      </aside>
    </div>
  );
}
