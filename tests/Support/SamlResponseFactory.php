<?php

namespace Tests\Support;

use DOMDocument;
use OneLogin\Saml2\Constants;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Throwaway IdP used only by tests. Keys are generated at runtime so no
 * private key is stored in the repository.
 */
final class SamlResponseFactory
{
    /** @return array{certificate: string, key: string} */
    public static function identityProvider(): array
    {
        $config = file_exists('/etc/ssl/openssl.cnf') ? ['config' => '/etc/ssl/openssl.cnf'] : [];

        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ] + $config);

        $options = ['digest_alg' => 'sha256'] + $config;
        $csr = openssl_csr_new(['commonName' => 'SAML Test IdP'], $key, $options);
        $x509 = openssl_csr_sign($csr, null, $key, 1, $options);

        openssl_x509_export($x509, $certificate);
        openssl_pkey_export($key, $privateKey, null, $options);

        return [
            'certificate' => str_replace("\n", '\\n', trim($certificate)),
            'key' => $privateKey,
        ];
    }

    /** @param array{certificate: string, key: string} $idp */
    public static function response(
        array $idp,
        string $requestId,
        string $acsUrl,
        string $issuer,
        string $audience,
        string $email,
        string $name,
        bool $signed = true,
        string $nameId = ''
    ): string {
        $now = time();
        $esc = static fn (string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $nameIdValue = $esc($nameId !== '' ? $nameId : $email);
        $issueInstant = gmdate('Y-m-d\TH:i:s\Z', $now);
        $until = gmdate('Y-m-d\TH:i:s\Z', $now + 600);

        $xml = '<?xml version="1.0"?>'
            .'<samlp:Response xmlns:samlp="'.Constants::NS_SAMLP.'" xmlns:saml="'.Constants::NS_SAML.'"'
            .' ID="_response1" Version="2.0" IssueInstant="'.$issueInstant.'"'
            .' Destination="'.$esc($acsUrl).'" InResponseTo="'.$esc($requestId).'">'
            .'<saml:Issuer>'.$esc($issuer).'</saml:Issuer>'
            .'<samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>'
            .'<saml:Assertion ID="_assertion1" Version="2.0" IssueInstant="'.$issueInstant.'">'
            .'<saml:Issuer>'.$esc($issuer).'</saml:Issuer>'
            .'<saml:Subject>'
            .'<saml:NameID Format="'.Constants::NAMEID_EMAIL_ADDRESS.'">'.$nameIdValue.'</saml:NameID>'
            .'<saml:SubjectConfirmation Method="'.Constants::CM_BEARER.'">'
            .'<saml:SubjectConfirmationData InResponseTo="'.$esc($requestId).'"'
            .' NotOnOrAfter="'.$until.'" Recipient="'.$esc($acsUrl).'"/>'
            .'</saml:SubjectConfirmation></saml:Subject>'
            .'<saml:Conditions NotBefore="'.$issueInstant.'" NotOnOrAfter="'.$until.'">'
            .'<saml:AudienceRestriction><saml:Audience>'.$esc($audience).'</saml:Audience></saml:AudienceRestriction>'
            .'</saml:Conditions>'
            .'<saml:AuthnStatement AuthnInstant="'.$issueInstant.'" SessionIndex="_session1">'
            .'<saml:AuthnContext><saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:Password</saml:AuthnContextClassRef></saml:AuthnContext>'
            .'</saml:AuthnStatement>'
            .'<saml:AttributeStatement>'
            .'<saml:Attribute Name="email"><saml:AttributeValue>'.$esc($email).'</saml:AttributeValue></saml:Attribute>'
            .'<saml:Attribute Name="name"><saml:AttributeValue>'.$esc($name).'</saml:AttributeValue></saml:Attribute>'
            .'</saml:AttributeStatement>'
            .'</saml:Assertion></samlp:Response>';

        $document = new DOMDocument;
        $document->loadXML($xml);

        if ($signed) {
            $assertion = $document->getElementsByTagNameNS(Constants::NS_SAML, 'Assertion')->item(0);
            $signature = new XMLSecurityDSig;
            $signature->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
            $signature->addReference(
                $assertion,
                XMLSecurityDSig::SHA256,
                ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', XMLSecurityDSig::EXC_C14N],
                ['id_name' => 'ID', 'overwrite' => false]
            );
            $key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
            $key->loadKey($idp['key']);
            $signature->sign($key, $assertion);

            // The SAML schema wants Signature right after Issuer. Moving it
            // does not change the signed bytes because the transform removes it.
            $signatureNode = $assertion->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'Signature')->item(0);
            $issuer = $assertion->getElementsByTagNameNS(Constants::NS_SAML, 'Issuer')->item(0);

            if ($signatureNode !== null && $issuer !== null) {
                $assertion->insertBefore($signatureNode, $issuer->nextSibling);
            }
        }

        return base64_encode((string) $document->saveXML());
    }
}
