#!/usr/bin/env python3
"""Praxisherz: OVA-Datei (OVF 1.0) aus einer VMDK-Festplatte (streamOptimized) bauen – für VMware, VirtualBox und Proxmox (Import ab 8.2).

  ova.py FESTPLATTE.vmdk KAPAZITAET_BYTES AUSGABE.ova [--kerne 4] [--speicher-mb 8192]

Aufbau wie von VMware und VirtualBox erwartet: tar mit zuerst der .ovf, dann der Festplatte und zuletzt der .mf (SHA-256 je Datei).
Hardware nach den Empfehlungen (4 Kerne, 8 GB); BIOS-Start, weil das Ubuntu-Cloud-Abbild BIOS und UEFI kann und alle Programme BIOS verstehen.
Netzwerkkarte E1000 und SCSI-Controller lsilogic: kennen alle drei Programme.
"""
from __future__ import annotations

import argparse
import hashlib
import io
import os
import tarfile
from pathlib import Path
from xml.sax.saxutils import escape

NAME = 'praxisherz'


def ovf(datei: str, groesse: int, kapazitaet: int, kerne: int, speicher_mb: int, version: str) -> str:
    """OVF-Beschreibung. Kapazität in Bytes (virtuelle Plattengröße), Größe = Dateigröße der VMDK."""
    return f'''<?xml version="1.0" encoding="UTF-8"?>
<Envelope vmw:buildId="praxisherz" xmlns="http://schemas.dmtf.org/ovf/envelope/1" xmlns:cim="http://schemas.dmtf.org/wbem/wscim/1/common"
  xmlns:ovf="http://schemas.dmtf.org/ovf/envelope/1" xmlns:rasd="http://schemas.dmtf.org/wbem/wscim/1/cim-schema/2/CIM_ResourceAllocationSettingData"
  xmlns:vmw="http://www.vmware.com/schema/ovf" xmlns:vssd="http://schemas.dmtf.org/wbem/wscim/1/cim-schema/2/CIM_VirtualSystemSettingData"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <References>
    <File ovf:href="{escape(datei)}" ovf:id="datei1" ovf:size="{groesse}"/>
  </References>
  <DiskSection>
    <Info>Virtuelle Festplatten</Info>
    <Disk ovf:capacity="{kapazitaet}" ovf:capacityAllocationUnits="byte" ovf:diskId="platte1" ovf:fileRef="datei1"
      ovf:format="http://www.vmware.com/interfaces/specifications/vmdk.html#streamOptimized"/>
  </DiskSection>
  <NetworkSection>
    <Info>Netzwerke</Info>
    <Network ovf:name="Praxisnetz">
      <Description>Netz der Praxis (Brücke)</Description>
    </Network>
  </NetworkSection>
  <VirtualSystem ovf:id="{NAME}">
    <Info>Praxisherz – Server für die Arztpraxis</Info>
    <Name>{NAME}</Name>
    <OperatingSystemSection ovf:id="94" vmw:osType="ubuntu64Guest">
      <Info>Betriebssystem</Info>
      <Description>Ubuntu Server 26.04 LTS (64 Bit)</Description>
    </OperatingSystemSection>
    <ProductSection>
      <Info>Produkt</Info>
      <Product>Praxisherz</Product>
      <Version>{escape(version)}</Version>
    </ProductSection>
    <VirtualHardwareSection>
      <Info>Virtuelle Hardware</Info>
      <System>
        <vssd:ElementName>Virtual Hardware Family</vssd:ElementName>
        <vssd:InstanceID>0</vssd:InstanceID>
        <vssd:VirtualSystemIdentifier>{NAME}</vssd:VirtualSystemIdentifier>
        <vssd:VirtualSystemType>vmx-14</vssd:VirtualSystemType>
      </System>
      <Item>
        <rasd:AllocationUnits>hertz * 10^6</rasd:AllocationUnits>
        <rasd:Description>Anzahl der Prozessoren</rasd:Description>
        <rasd:ElementName>{kerne} Prozessoren</rasd:ElementName>
        <rasd:InstanceID>1</rasd:InstanceID>
        <rasd:ResourceType>3</rasd:ResourceType>
        <rasd:VirtualQuantity>{kerne}</rasd:VirtualQuantity>
      </Item>
      <Item>
        <rasd:AllocationUnits>byte * 2^20</rasd:AllocationUnits>
        <rasd:Description>Arbeitsspeicher</rasd:Description>
        <rasd:ElementName>{speicher_mb} MB Arbeitsspeicher</rasd:ElementName>
        <rasd:InstanceID>2</rasd:InstanceID>
        <rasd:ResourceType>4</rasd:ResourceType>
        <rasd:VirtualQuantity>{speicher_mb}</rasd:VirtualQuantity>
      </Item>
      <Item>
        <rasd:Address>0</rasd:Address>
        <rasd:Description>SCSI-Controller</rasd:Description>
        <rasd:ElementName>SCSI-Controller 0</rasd:ElementName>
        <rasd:InstanceID>3</rasd:InstanceID>
        <rasd:ResourceSubType>lsilogic</rasd:ResourceSubType>
        <rasd:ResourceType>6</rasd:ResourceType>
      </Item>
      <Item>
        <rasd:AddressOnParent>0</rasd:AddressOnParent>
        <rasd:ElementName>Festplatte 1</rasd:ElementName>
        <rasd:HostResource>ovf:/disk/platte1</rasd:HostResource>
        <rasd:InstanceID>4</rasd:InstanceID>
        <rasd:Parent>3</rasd:Parent>
        <rasd:ResourceType>17</rasd:ResourceType>
      </Item>
      <Item>
        <rasd:AddressOnParent>7</rasd:AddressOnParent>
        <rasd:AutomaticAllocation>true</rasd:AutomaticAllocation>
        <rasd:Connection>Praxisnetz</rasd:Connection>
        <rasd:Description>Netzwerkkarte E1000</rasd:Description>
        <rasd:ElementName>Netzwerkkarte 1</rasd:ElementName>
        <rasd:InstanceID>5</rasd:InstanceID>
        <rasd:ResourceSubType>E1000</rasd:ResourceSubType>
        <rasd:ResourceType>10</rasd:ResourceType>
      </Item>
    </VirtualHardwareSection>
  </VirtualSystem>
</Envelope>
'''


def sha256(daten: bytes) -> str:
    return hashlib.sha256(daten).hexdigest()


def datei_sha256(p: Path) -> str:
    h = hashlib.sha256()
    with p.open('rb') as f:
        for block in iter(lambda: f.read(1 << 20), b''):
            h.update(block)
    return h.hexdigest()


def bauen(vmdk: Path, kapazitaet: int, ziel: Path, kerne: int = 4, speicher_mb: int = 8192, version: str = '') -> None:
    plattenname = f'{NAME}-platte1.vmdk'
    beschreibung = ovf(plattenname, vmdk.stat().st_size, kapazitaet, kerne, speicher_mb, version).encode('utf-8')
    manifest = (f'SHA256({NAME}.ovf)= {sha256(beschreibung)}\n' f'SHA256({plattenname})= {datei_sha256(vmdk)}\n').encode('ascii')
    tmp = ziel.with_suffix('.tmp')
    # Format „ustar“: von VMware und VirtualBox gelesen (keine erweiterten Kopfzeilen).
    with tarfile.open(tmp, 'w', format=tarfile.USTAR_FORMAT) as t:
        for name, daten in ((f'{NAME}.ovf', beschreibung),):
            info = tarfile.TarInfo(name)
            info.size, info.mode, info.mtime = len(daten), 0o644, 0
            t.addfile(info, io.BytesIO(daten))
        info = t.gettarinfo(str(vmdk), arcname=plattenname)
        info.mode, info.mtime, info.uid, info.gid, info.uname, info.gname = 0o644, 0, 0, 0, '', ''
        with vmdk.open('rb') as f:
            t.addfile(info, f)
        info = tarfile.TarInfo(f'{NAME}.mf')
        info.size, info.mode, info.mtime = len(manifest), 0o644, 0
        t.addfile(info, io.BytesIO(manifest))
    os.replace(tmp, ziel)


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    p.add_argument('vmdk')
    p.add_argument('kapazitaet', type=int)
    p.add_argument('ziel')
    p.add_argument('--kerne', type=int, default=4)
    p.add_argument('--speicher-mb', type=int, default=8192)
    p.add_argument('--version', default='')
    a = p.parse_args()
    bauen(Path(a.vmdk), a.kapazitaet, Path(a.ziel), a.kerne, a.speicher_mb, a.version)
