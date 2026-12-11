'use client';

import dynamic from 'next/dynamic';
import { useGroupsPage } from '@/hooks/groups/useGroupsPage';
import GroupsHeader from './GroupsHeader';
import GroupsNotices from './GroupsNotices';
import GroupsOverview from './GroupsOverview';
import GroupsContent from './GroupsContent';

const GroupFormModal = dynamic(() => import('./GroupFormModal'), { ssr: false });
const GroupDetailModal = dynamic(() => import('./GroupDetailModal'), { ssr: false });
const GroupSessionModal = dynamic(() => import('./GroupSessionModal'), { ssr: false });
const GroupDeleteModal = dynamic(() => import('./GroupDeleteModal'), { ssr: false });

export default function GroupsClient() {
  const state = useGroupsPage();

  return (
    <div className="w-full space-y-6 pb-8">
      <GroupsHeader {...state} />
      <GroupsNotices {...state} />
      <GroupsOverview {...state} />
      <GroupsContent {...state} />
      <GroupFormModal {...state} />
      <GroupDetailModal {...state} />
      <GroupSessionModal {...state} />
      <GroupDeleteModal {...state} />
    </div>
  );
}
