export const mockOrders = [
  {
    id: "ORD-20231015-01",
    customerId: 2, // Matches "c dung" (0912181236)
    date: "15/10/2023 14:30",
    total: 1350000,
    staffName: "anh Vũ c",
    branch: "Trang quản trị POS",
    note: "",
    items: [
      { sku: "100861007", name: "Bimbosan 1 400g", quantity: 3, price: 450000, discount: 0, returnedQuantity: 0 }
    ]
  },
  {
    id: "ORD-20231010-45",
    customerId: 2,
    date: "10/10/2023 09:15",
    total: 800000,
    staffName: "chị Linh",
    branch: "Chi nhánh Quận 1",
    note: "Giao hàng tận nơi",
    items: [
      { sku: "200123456", name: "Sữa bột Aptamil Úc số 1", quantity: 1, price: 800000, discount: 0, returnedQuantity: 0 }
    ]
  },
  {
    id: "ORD-20231101-12",
    customerId: 3, // Matches another customer
    date: "01/11/2023 16:45",
    total: 450000,
    staffName: "anh Vũ c",
    branch: "Trang quản trị POS",
    note: "",
    items: [
      { sku: "100861007", name: "Bimbosan 1 400g", quantity: 1, price: 450000, discount: 0, returnedQuantity: 0 }
    ]
  }
];
