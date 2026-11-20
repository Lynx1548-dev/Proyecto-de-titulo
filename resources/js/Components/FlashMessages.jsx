import { usePage } from '@inertiajs/react';

function FlashMessages() {
  const { flash } = usePage().props;
  return (
    <>
      {flash?.success && <div role="status" className="mb-6 rounded-xl border border-green-300 bg-green-50 p-4 text-green-900">{flash.success}</div>}
      {flash?.notice && <div role="status" className="mb-6 rounded-xl border border-blue-300 bg-blue-50 p-4 text-blue-900">{flash.notice}</div>}
    </>
  );
}

export default FlashMessages;
