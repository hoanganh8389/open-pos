import { Outlet } from 'react-router-dom';
import { SidebarRail } from './SidebarRail';
import { TopBar } from './TopBar';

export function AppShell() {
  return (
    <div className="flex h-screen w-full bg-background text-foreground">
      <SidebarRail />
      <div className="flex flex-1 flex-col overflow-hidden">
        <TopBar />
        <main className="min-h-0 flex-1 overflow-hidden bg-muted/30">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
