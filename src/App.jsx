import React from 'react';
import { Routes, Route } from 'react-router-dom';
import POS from './pages/POS';

function App() {
  return (
    <Routes>
      <Route path="/" element={<POS />} />
      {/* 
        In the compact layout, other sections (like dashboard, settings) 
        are typically rendered in a modal overlay over the POS screen,
        or they can have their own routes if we prefer standard navigation.
        For now, the main route is the POS. 
      */}
      <Route path="/dashboard" element={<div className="p-4">Tổng quan Modal/Page</div>} />
      <Route path="*" element={<div className="p-4">404 - Not Found</div>} />
    </Routes>
  );
}

export default App;
