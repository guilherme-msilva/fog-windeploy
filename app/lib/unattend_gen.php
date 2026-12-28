<?php
/**
 * FOGWinDeploy - unattend.xml / autounattend.xml generator & parser
 */

declare(strict_types=1);

function fwd_xml_escape(string $s): string {
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function fwd_encode_unattend_password(string $password): string {
    $utf16 = mb_convert_encoding($password . 'Password', 'UTF-16LE', 'UTF-8');
    return base64_encode($utf16);
}

function fwd_generate_unattend_xml(array $p): string {
    $lang       = fwd_xml_escape((string)($p['language'] ?? 'pt-BR'));
    $input      = fwd_xml_escape((string)($p['input_locale'] ?? '0416:00000416'));
    $tz         = fwd_xml_escape((string)($p['timezone'] ?? 'E. South America Standard Time'));
    $adminName  = fwd_xml_escape((string)($p['admin_user'] ?? 'Admin'));
    $adminPass  = (string)($p['admin_password'] ?? '');
    $adminGroup = fwd_xml_escape((string)($p['admin_group'] ?? 'Administrators'));
    $pcName     = fwd_xml_escape((string)($p['computer_name'] ?? '*'));

    // AutoLogon mode: 'off' | 'count' | 'unlimited'
    $autoMode   = (string)($p['auto_logon_mode'] ?? (!empty($p['auto_logon']) ? 'count' : 'off'));
    $logonCount = max(1, (int)($p['logon_count'] ?? 1));

    $hideEula     = !empty($p['hide_eula']) ? 'true' : 'false';
    $hideWireless = !empty($p['hide_wireless']) ? 'true' : 'false';
    $hideOnline   = !empty($p['hide_online_account']) ? 'true' : 'false';
    $hideLocal    = !empty($p['hide_local_account']) ? 'true' : 'false';
    $skipOobe     = !empty($p['skip_oobe']) ? 'true' : 'false';

    $encodedPass = fwd_encode_unattend_password($adminPass);

    $commands = [];
    if (!empty($p['run_bootstrap'])) {
        $commands[] = [
            'desc' => 'Run FOGWinDeploy bootstrap script',
            'cmd'  => 'powershell.exe -NoProfile -ExecutionPolicy Bypass -File %systemdrive%\\scripts\\bootstrap.ps1',
        ];
    }
    foreach ((array)($p['custom_commands'] ?? []) as $cmd) {
        $cmd = trim((string)$cmd);
        if ($cmd !== '') {
            $commands[] = ['desc' => 'Custom first logon command', 'cmd' => $cmd];
        }
    }

    $commandsXml = '';
    if (!empty($commands)) {
        $items = [];
        $order = 1;
        foreach ($commands as $c) {
            $items[] = sprintf(
                "                <SynchronousCommand wcm:action=\"add\">\n                    <Order>%d</Order>\n                    <Description>%s</Description>\n                    <CommandLine>%s</CommandLine>\n                </SynchronousCommand>",
                $order++,
                fwd_xml_escape($c['desc']),
                fwd_xml_escape($c['cmd'])
            );
        }
        $commandsXml = "\n            <FirstLogonCommands>\n" . implode("\n", $items) . "\n            </FirstLogonCommands>";
    }

    $autoLogonXml = '';
    if ($autoMode === 'count' || $autoMode === 'unlimited') {
        $countTag = $autoMode === 'count' ? "\n                <LogonCount>{$logonCount}</LogonCount>" : '';
        $autoLogonXml = <<<XML

            <AutoLogon>
                <Password>
                    <Value>{$encodedPass}</Value>
                    <PlainText>false</PlainText>
                </Password>
                <Enabled>true</Enabled>{$countTag}
                <Username>{$adminName}</Username>
            </AutoLogon>
XML;
    }

    $domainXml = '';
    if (!empty($p['domain_join_enabled']) && !empty($p['domain_name'])) {
        $domName = fwd_xml_escape((string)$p['domain_name']);
        $domUser = fwd_xml_escape((string)($p['domain_user'] ?? ''));
        $domPass = fwd_xml_escape((string)($p['domain_password'] ?? ''));
        $domOu   = trim((string)($p['domain_ou'] ?? ''));
        $ouTag   = $domOu !== '' ? "\n            <MachineObjectOU>" . fwd_xml_escape($domOu) . "</MachineObjectOU>" : '';
        $domainXml = <<<XML

        <component name="Microsoft-Windows-UnattendedJoin" processorArchitecture="amd64" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS" xmlns:wcm="http://schemas.microsoft.com/WMIConfig/2002/State" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
            <Identification>
                <Credentials>
                    <Domain>{$domName}</Domain>
                    <Username>{$domUser}</Username>
                    <Password>{$domPass}</Password>
                </Credentials>
                <JoinDomain>{$domName}</JoinDomain>{$ouTag}
            </Identification>
        </component>
XML;
    }

    $userAccountXml = '';
    if (!empty($p['create_local_admin'])) {
        $userAccountXml = <<<XML

            <UserAccounts>
                <LocalAccounts>
                    <LocalAccount wcm:action="add">
                        <Password>
                            <Value>{$encodedPass}</Value>
                            <PlainText>false</PlainText>
                        </Password>
                        <Name>{$adminName}</Name>
                        <Group>{$adminGroup}</Group>
                    </LocalAccount>
                </LocalAccounts>
            </UserAccounts>
XML;
    }

    return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<unattend xmlns="urn:schemas-microsoft-com:unattend">
    <settings pass="windowsPE">
        <component name="Microsoft-Windows-International-Core-WinPE" processorArchitecture="amd64" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS" xmlns:wcm="http://schemas.microsoft.com/WMIConfig/2002/State" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
            <SetupUILanguage>
                <UILanguage>{$lang}</UILanguage>
            </SetupUILanguage>
            <InputLocale>{$input}</InputLocale>
            <SystemLocale>{$lang}</SystemLocale>
            <UILanguage>{$lang}</UILanguage>
            <UserLocale>{$lang}</UserLocale>
        </component>
        <component name="Microsoft-Windows-Setup" processorArchitecture="amd64" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS" xmlns:wcm="http://schemas.microsoft.com/WMIConfig/2002/State" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
            <UserData>
                <AcceptEula>{$hideEula}</AcceptEula>
            </UserData>
        </component>
    </settings>
    <settings pass="specialize">
        <component name="Microsoft-Windows-Shell-Setup" processorArchitecture="amd64" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS" xmlns:wcm="http://schemas.microsoft.com/WMIConfig/2002/State" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
            <ComputerName>{$pcName}</ComputerName>
            <TimeZone>{$tz}</TimeZone>
        </component>
        <component name="Microsoft-Windows-Deployment" processorArchitecture="amd64" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS" xmlns:wcm="http://schemas.microsoft.com/WMIConfig/2002/State" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
            <ExtendOSPartition>
                <Extend>true</Extend>
            </ExtendOSPartition>
        </component>{$domainXml}
    </settings>
    <settings pass="oobeSystem">
        <component name="Microsoft-Windows-International-Core" processorArchitecture="amd64" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS" xmlns:wcm="http://schemas.microsoft.com/WMIConfig/2002/State" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
            <InputLocale>{$input}</InputLocale>
            <SystemLocale>{$lang}</SystemLocale>
            <UILanguage>{$lang}</UILanguage>
            <UserLocale>{$lang}</UserLocale>
        </component>
        <component name="Microsoft-Windows-Shell-Setup" processorArchitecture="amd64" publicKeyToken="31bf3856ad364e35" language="neutral" versionScope="nonSxS" xmlns:wcm="http://schemas.microsoft.com/WMIConfig/2002/State" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">{$autoLogonXml}{$commandsXml}
            <OOBE>
                <HideEULAPage>{$hideEula}</HideEULAPage>
                <HideWirelessSetupInOOBE>{$hideWireless}</HideWirelessSetupInOOBE>
                <HideOnlineAccountScreens>{$hideOnline}</HideOnlineAccountScreens>
                <HideOEMRegistrationScreen>true</HideOEMRegistrationScreen>
                <HideLocalAccountScreen>{$hideLocal}</HideLocalAccountScreen>
                <SkipMachineOOBE>{$skipOobe}</SkipMachineOOBE>
                <SkipUserOOBE>{$skipOobe}</SkipUserOOBE>
                <UnattendEnableRetailDemo>false</UnattendEnableRetailDemo>
            </OOBE>{$userAccountXml}
        </component>
    </settings>
</unattend>
XML;
}

/**
 * Parses an existing unattend.xml / autounattend.xml string into a FOGWinDeploy profile array.
 */
function fwd_parse_unattend_xml(string $xmlContent): ?array {
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    if (!$dom->loadXML($xmlContent)) {
        return null;
    }
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('u', 'urn:schemas-microsoft-com:unattend');

    $val = function (string $query) use ($xpath): string {
        $nodes = $xpath->query($query);
        return ($nodes && $nodes->length > 0) ? trim((string)$nodes->item(0)->textContent) : '';
    };
    $boolVal = fn(string $query): bool => strtolower($val($query)) === 'true';

    $lang = $val('//u:UILanguage');
    $input = $val('//u:InputLocale');
    $tz = $val('//u:TimeZone');
    $pcName = $val('//u:ComputerName');

    $adminUser = $val('//u:LocalAccount/u:Name');
    $adminGroup = $val('//u:LocalAccount/u:Group');

    $autoEnabled = $boolVal('//u:AutoLogon/u:Enabled');
    $logonCountStr = $val('//u:AutoLogon/u:LogonCount');
    $autoMode = 'off';
    $logonCount = 1;
    if ($autoEnabled) {
        if ($logonCountStr !== '' && is_numeric($logonCountStr)) {
            $autoMode = 'count';
            $logonCount = max(1, (int)$logonCountStr);
        } else {
            $autoMode = 'unlimited';
        }
    }

    $domName = $val('//u:JoinDomain');
    $domUser = $val('//u:Identification/u:Credentials/u:Username');
    $domOu   = $val('//u:MachineObjectOU');

    $runBootstrap = false;
    $customCmds = [];
    $cmdNodes = $xpath->query('//u:FirstLogonCommands/u:SynchronousCommand/u:CommandLine');
    if ($cmdNodes) {
        foreach ($cmdNodes as $node) {
            $c = trim((string)$node->textContent);
            if ($c === '') continue;
            if (stripos($c, 'bootstrap.ps1') !== false) {
                $runBootstrap = true;
            } else {
                $customCmds[] = $c;
            }
        }
    }

    return [
        'language'            => $lang !== '' ? $lang : 'pt-BR',
        'input_locale'        => $input !== '' ? $input : '0416:00000416',
        'timezone'            => $tz !== '' ? $tz : 'E. South America Standard Time',
        'computer_name'       => $pcName !== '' ? $pcName : '*',
        'create_local_admin'  => $adminUser !== '',
        'admin_user'          => $adminUser !== '' ? $adminUser : 'Admin',
        'admin_password'      => '',
        'admin_group'         => $adminGroup !== '' ? $adminGroup : 'Administrators',
        'auto_logon_mode'     => $autoMode,
        'logon_count'         => $logonCount,
        'hide_eula'           => $boolVal('//u:OOBE/u:HideEULAPage') || $boolVal('//u:AcceptEula'),
        'hide_wireless'       => $boolVal('//u:OOBE/u:HideWirelessSetupInOOBE'),
        'hide_online_account' => $boolVal('//u:OOBE/u:HideOnlineAccountScreens'),
        'hide_local_account'  => $boolVal('//u:OOBE/u:HideLocalAccountScreen'),
        'skip_oobe'           => $boolVal('//u:OOBE/u:SkipMachineOOBE') || $boolVal('//u:OOBE/u:SkipUserOOBE'),
        'domain_join_enabled' => $domName !== '',
        'domain_name'         => $domName,
        'domain_user'         => $domUser,
        'domain_password'     => '',
        'domain_ou'           => $domOu,
        'run_bootstrap'       => $runBootstrap,
        'custom_commands'     => $customCmds,
    ];
}
