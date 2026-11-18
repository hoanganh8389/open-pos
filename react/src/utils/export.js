import * as XLSX from 'xlsx';

export const exportTableToExcel = (tableId, filename) => {
  const table = document.getElementById(tableId);
  if (!table) return false;
  
  try {
    // Convert HTML table to Excel workbook
    const wb = XLSX.utils.table_to_book(table, { sheet: "Sheet1" });
    
    // Write and download the file
    XLSX.writeFile(wb, `${filename}.xlsx`);
    return true;
  } catch (error) {
    console.error("Lỗi khi xuất file Excel:", error);
    return false;
  }
};
