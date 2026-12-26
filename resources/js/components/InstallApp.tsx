import { usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    CloseButton,
    Group,
    Image,
    List,
    Menu,
    Modal,
    Paper,
    SimpleGrid,
    Stack,
    Text,
} from '@mantine/core';
import { useLocalStorage } from '@mantine/hooks';
import { IconDeviceMobileDown } from '@tabler/icons-react';
import { useState } from 'react';

import { t } from '@/lib/i18n';
import { useInstall, type InstallWay } from '@/lib/installApp';

/** In the menu of the account, for as long as it is not installed. */
export function InstallItem() {
    const { way, ask } = useInstall();
    const [explaining, setExplaining] = useState(false);

    if (way === null) {
        return null;
    }

    return (
        <>
            <Menu.Item
                leftSection={<IconDeviceMobileDown size={18} />}
                closeMenuOnClick={way === 'ask'}
                onClick={() => (way === 'ask' ? void ask() : setExplaining(true))}
            >
                {t('Install the app')}
            </Menu.Item>
            <Steps way={way} opened={explaining} onClose={() => setExplaining(false)} />
        </>
    );
}

/** Offers it once on a phone. Closing it leaves the item in the menu. */
export function InstallBanner() {
    const { way, ask } = useInstall();
    const [isClosed, setClosed] = useLocalStorage({ key: 'install-closed', defaultValue: false });
    const [explaining, setExplaining] = useState(false);

    if (way === null || isClosed) {
        return null;
    }

    return (
        <Paper p="sm" mb="md" hiddenFrom="md" className="no-print">
            <Group wrap="nowrap" gap="sm">
                <IconDeviceMobileDown size={26} aria-hidden style={{ flexShrink: 0 }} />
                <Text size="sm" flex={1}>
                    {t('Keep this on your phone like an app.')}
                </Text>
                <Button size="sm" onClick={() => (way === 'ask' ? void ask() : setExplaining(true))}>
                    {t('Install')}
                </Button>
                <CloseButton aria-label={t('Close')} onClick={() => setClosed(true)} />
            </Group>
            <Steps way={way} opened={explaining} onClose={() => setExplaining(false)} />
        </Paper>
    );
}

type StepsProps = { way: InstallWay; opened: boolean; onClose: () => void };

function Steps({ way, opened, onClose }: StepsProps) {
    return (
        <Modal opened={opened} onClose={onClose} title={t('Install the app')} size="sm">
            {way === 'apple' ? <AppleList /> : <AndroidList />}
        </Modal>
    );
}

const AppleList = () => (
    <List type="ordered" spacing="xs">
        <List.Item>{t('Open this page in Safari.')}</List.Item>
        <List.Item>{t('Press the share button (a square with an arrow up).')}</List.Item>
        <List.Item>{t('Choose “Add to Home Screen”, then “Add”.')}</List.Item>
    </List>
);

const AndroidList = () => (
    <List type="ordered" spacing="xs">
        <List.Item>{t('Open this page in Chrome.')}</List.Item>
        <List.Item>{t('Press the three dots at the top right.')}</List.Item>
        <List.Item>{t('Choose “Install app” or “Add to Home screen”.')}</List.Item>
    </List>
);

/** On a computer: how to get the application onto a phone. */
export function PhoneWindow({ onClose }: { onClose: () => void }) {
    const { phone_url } = usePage().props;

    return (
        <Modal opened onClose={onClose} title={t('Use on your phone')} size="md">
            {phone_url === null ? (
                <Text>
                    {t(
                        'This address works only on this computer. A phone can open the application once it has an https address.',
                    )}
                </Text>
            ) : (
                <Stack>
                    <Stack align="center" gap="xs">
                        <Image src="/account/phone-code" alt={t('Code to scan')} w={220} h={220} radius="md" />
                        <Text size="sm" c="dimmed" ta="center">
                            {t('Scan this with the camera of the phone, or type the address:')}
                        </Text>
                        <Text fw={650}>{phone_url}</Text>
                    </Stack>
                    {phone_url.startsWith('http:') && (
                        <Alert color="orange">
                            {t(
                                'The phone must be on the same Wi-Fi as this computer, and the computer must be on. To install it fully and use it anywhere, the application needs an https address.',
                            )}
                        </Alert>
                    )}
                    <SimpleGrid cols={{ base: 1, xs: 2 }}>
                        <div>
                            <Text fw={650} mb="xs">
                                Android
                            </Text>
                            <AndroidList />
                        </div>
                        <div>
                            <Text fw={650} mb="xs">
                                iPhone
                            </Text>
                            <AppleList />
                        </div>
                    </SimpleGrid>
                </Stack>
            )}
        </Modal>
    );
}
