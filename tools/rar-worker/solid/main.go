// Fixed streaming protocol: no filesystem extraction, no archive-controlled arguments.
package main

import (
	"bufio"
	"encoding/binary"
	"errors"
	"io"
	"os"
	"unicode/utf8"

	"github.com/nwaples/rardecode/v2"
)

const maxMember = 64 << 20
const maxTotal = 1 << 30

func stream(input io.Reader, output io.Writer) error {
	r, err := rardecode.NewReader(input, rardecode.MaxDictionarySize(16<<20))
	if err != nil { return err }
	var total int64
	for count := 0; ; count++ {
		h, err := r.Next()
		if err == io.EOF { _, err = output.Write([]byte{0}); return err }
		if err != nil { return err }
		if count >= 20000 || h.UnPackedSize < 0 || h.UnPackedSize > maxMember ||
			total+h.UnPackedSize > maxTotal || !utf8.ValidString(h.Name) ||
			len(h.Name) == 0 || len(h.Name) > 1024 {
			return errors.New("invalid entry")
		}
		kind := byte(1)
		if h.Mode().IsDir() {
			if h.UnPackedSize != 0 { return errors.New("directory payload") }
			kind = 2
		} else if !h.Mode().IsRegular() {
			return errors.New("nonregular entry")
		}
		if _, err := output.Write([]byte{kind}); err != nil { return err }
		if err := binary.Write(output,binary.LittleEndian,uint16(len(h.Name))); err != nil { return err }
		if err := binary.Write(output,binary.LittleEndian,uint64(h.UnPackedSize)); err != nil { return err }
		if _, err := io.WriteString(output,h.Name); err != nil { return err }
		if _, err := io.CopyN(output,r,h.UnPackedSize); err != nil { return err }
		// Read to real entry EOF to trigger checksum validation; never silently skip.
		var tail [1]byte
		if n,err := r.Read(tail[:]); n != 0 || err != io.EOF { return errors.New("entry not complete") }
		total += h.UnPackedSize
	}
}

func main() {
	// Source comes exclusively from the parent's already validated read-only FD.
	// No command-line paths, password or file selection.
	if len(os.Args) != 1 { os.Exit(1) }
	out := bufio.NewWriterSize(os.Stdout,64<<10)
	if err := stream(os.Stdin,out); err != nil { os.Exit(1) }
	if err := out.Flush(); err != nil { os.Exit(1) }
}
