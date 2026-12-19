import {extensionConfig} from '../../../app/js/vite.preset.mjs';

export default extensionConfig({
  context: import.meta.dirname,
  entry: {
    index: './src/index.ts',
    'product-index': './src/views/admin/ProductIndex.tsx',
    'product-edit': './src/views/admin/ProductEdit.tsx',
    category: './src/views/admin/Category.tsx',
    'order-index': './src/views/admin/OrderIndex.tsx',
    'order-detail': './src/views/admin/OrderDetail.tsx',
    'inventory-index': './src/views/admin/InventoryIndex.tsx',
    'review-index': './src/views/admin/ReviewIndex.tsx',
    'invoice-index': './src/views/admin/InvoiceIndex.tsx',
    'after-sale-index': './src/views/admin/AfterSaleIndex.tsx',
    'after-sale-detail': './src/views/admin/AfterSaleDetail.tsx',
    'dashboard-widget': './src/views/admin/DashboardWidget.tsx',
    settings: './src/views/admin/Settings.tsx',
    print: './src/views/admin/print.ts',
    product: './src/views/site/product.ts',
    cart: './src/views/site/Cart.tsx',
    checkout: './src/views/site/Checkout.tsx',
    payment: './src/views/site/Payment.tsx'
  },
  less: {
    'css/shop.css': '../less/shop.less',
    'css/shop-admin.css': '../less/shop-admin.less'
  }
});
