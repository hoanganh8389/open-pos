import React from 'react';
import { Routes, Route } from 'react-router-dom';
import POS from './pages/POS';

function App() {
  return (
    <Routes>
      <Route path="/" element={<POS />} />
      <Route path="*" element={<div className="p-4 flex items-center justify-center min-h-screen text-slate-500">404 - Not Found</div>} />
    </Routes>
  );
}

export default App;
