import React, { useState, useEffect, useRef } from 'react';
import { useCartStore } from '../../store/useCartStore';
import { mockCustomers } from '../../data/mockCustomers';
import { useUIStore } from '../../store/useUIStore';

export default function CustomerSearchDropdown({ keyword, setKeyword }) {
  const [results, setResults] = useState([]);
  const [isOpen, setIsOpen] = useState(false);
  const dropdownRef = useRef(null);
  const setCustomer = useCartStore((state) => state.setCustomer);
  const { openCreateCustomerModal } = useUIStore();

  useEffect(() => {
    if (keyword.length >= 2) {
      const lowerKeyword = keyword.toLowerCase();
      const filtered = mockCustomers.filter(c => 
        c.name.toLowerCase().includes(lowerKeyword) || 
        c.phone.includes(lowerKeyword)
      );
      setResults(filtered);
      setIsOpen(true);
    } else {
      setResults([]);
      setIsOpen(false);
    }
  }, [keyword]);

  // Close dropdown when clicking outside
  useEffect(() => {
    function handleClickOutside(event) {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target)) {
        setIsOpen(false);
      }
    }
    document.addEventListener("mousedown", handleClickOutside);
    return () => document.removeEventListener("mousedown", handleClickOutside);
  }, []);

  const handleSelect = (customer) => {
    setCustomer(customer);
    setKeyword('');
    setIsOpen(false);
  };

  if (!isOpen) return null;

  return (
    <div ref={dropdownRef} className="pos-compact-customer-dropdown">
      
      {/* Sticky Header Actions matching WP layout */}
      <div className="pos-compact-customer-dropdown__sticky">
        <div className="pos-compact-customer-dropdown__actions">
          <button type="button" className="pos-compact-customer-dropdown__action" onClick={() => handleSelect(mockCustomers[0])}>Khách lẻ</button>
          <button 
            type="button" 
            className="pos-compact-customer-dropdown__action pos-compact-customer-dropdown__action--primary"
            onClick={() => {
              openCreateCustomerModal(keyword);
              setIsOpen(false);
            }}
          >
            + Tạo khách
          </button>
        </div>
      </div>

      {results.length > 0 ? (
        <div>
          {results.map((customer) => (
            <div 
              key={customer.id} 
              className="pos-compact-customer-dropdown__item"
              onClick={() => handleSelect(customer)}
            >
              <div className="flex items-center justify-between gap-2">
                <span className="pos-compact-customer-dropdown__name">{customer.name}</span>
                {customer.orderCount > 0 && (
                  <span className="text-[9px] rounded-full bg-cyan-100 px-1.5 py-0.5 text-cyan-700">
                    {customer.orderCount} đơn
                  </span>
                )}
              </div>
              <div className="pos-compact-customer-dropdown__meta">{customer.phone}</div>
            </div>
          ))}
        </div>
      ) : (
        <div className="p-2 text-center text-[10px] text-gray-500">
          Không tìm thấy khách phù hợp.
        </div>
      )}
    </div>
  );
}
